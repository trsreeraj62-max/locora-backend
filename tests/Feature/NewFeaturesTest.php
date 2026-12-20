<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NewFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $visitor;
    private User $contributor;
    private User $admin;
    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CategorySeeder::class]);

        $visitorRole = Role::where('slug', Role::VISITOR)->firstOrFail();
        $contributorRole = Role::where('slug', Role::CONTRIBUTOR)->firstOrFail();
        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();
        $cat = Category::where('slug', 'waterfalls')->firstOrFail();

        $this->visitor = User::create([
            'role_id' => $visitorRole->id,
            'name' => 'Visitor One',
            'email' => 'vis-feat@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->contributor = User::create([
            'role_id' => $contributorRole->id,
            'name' => 'Contributor One',
            'email' => 'con-feat@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin One',
            'email' => 'adm-feat@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->place = Place::create([
            'contributor_id' => $this->contributor->id,
            'category_id' => $cat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'Athirappilly Quiet Bend',
            'slug' => 'athirappilly-quiet-bend',
            'description' => 'Scenic river overlook.',
            'district' => 'Thrissur',
            'address' => 'Old Forest Gate Road',
            'latitude' => 10.2850,
            'longitude' => 76.5690,
            'verification_status' => Place::STATUS_APPROVED,
            'verified_by' => $this->admin->id,
            'verified_at' => now(),
        ]);
    }

    public function test_incorrect_location_report_workflow_and_coordinate_safety(): void
    {
        $vToken = $this->visitor->createToken('v')->plainTextToken;
        $aToken = $this->admin->createToken('a')->plainTextToken;

        // Missing coords and address should fail validation
        $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/report-location", [
                'description' => 'Marker looks wrong on the map.',
            ])
            ->assertStatus(422);

        // Submit valid incorrect location report
        $reportResp = $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/report-location", [
                'description' => 'The actual trailhead pin is 300m east near the footbridge.',
                'suggested_latitude' => 10.2875,
                'suggested_longitude' => 76.5720,
                'suggested_address' => 'New Footbridge Entrance',
            ])
            ->assertCreated()
            ->assertJsonPath('data.report_category', 'incorrect_location')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.coordinates_applied', false);

        $reportId = $reportResp->json('data.id');

        // CRITICAL: Coordinates must NOT automatically change before admin approval
        $this->place->refresh();
        $this->assertEquals(10.2850, $this->place->latitude);
        $this->assertEquals(76.5690, $this->place->longitude);

        // Duplicate open report by same user for same place is prevented
        $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/report-location", [
                'description' => 'Submitting duplicate report for the same marker.',
                'suggested_latitude' => 10.2876,
                'suggested_longitude' => 76.5721,
            ])
            ->assertStatus(409);

        // Admin views location reports, resolves with apply_coordinates = true
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->getJson('/api/admin/location-reports')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($aToken)
            ->patchJson("/api/admin/location-reports/{$reportId}", [
                'status' => 'resolved',
                'apply_coordinates' => true,
                'admin_notes' => 'Confirmed via satellite imagery.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.coordinates_applied', true);

        // Confirmed coordinates are now persisted
        $this->place->refresh();
        $this->assertEquals(10.2875, $this->place->latitude);
        $this->assertEquals(76.5720, $this->place->longitude);
        $this->assertEquals('New Footbridge Entrance', $this->place->address);

        // Rejecting a report requires a reason
        $this->app['auth']->forgetGuards();
        $secondReportId = $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/report-location", [
                'description' => 'Another suggested adjustment.',
                'suggested_latitude' => 10.2900,
                'suggested_longitude' => 76.5800,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->patchJson("/api/admin/location-reports/{$secondReportId}", [
                'status' => 'rejected',
            ])
            ->assertStatus(422);

        $this->withToken($aToken)
            ->patchJson("/api/admin/location-reports/{$secondReportId}", [
                'status' => 'rejected',
                'admin_notes' => 'Suggested point is private property.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_community_photo_gallery_submission_approval_and_rejection(): void
    {
        Storage::fake('public');
        $cToken = $this->contributor->createToken('c')->plainTextToken;
        $aToken = $this->admin->createToken('a')->plainTextToken;

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        // Contributor submits gallery photo -> starts pending
        $uploadResp = $this->withToken($cToken)
            ->post('/api/gallery', [
                'place_id' => $this->place->id,
                'photo' => UploadedFile::fake()->createWithContent('sunrise.png', $tinyPng),
                'caption' => 'Early morning mist over the river',
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $photoId = $uploadResp->json('data.id');

        // Public gallery must NOT include pending photos
        $this->getJson('/api/gallery')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Contributor sees own pending photo
        $this->withToken($cToken)
            ->getJson('/api/my-gallery')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');

        // Admin approves photo
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/admin/gallery/{$photoId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // Now public gallery returns the approved photo with destination & contributor name
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/gallery')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.place.name', 'Athirappilly Quiet Bend')
            ->assertJsonPath('data.0.uploader.name', 'Contributor One');

        // Second upload rejected by admin stays hidden and records rejection reason
        $this->app['auth']->forgetGuards();
        $badId = $this->withToken($cToken)
            ->post('/api/gallery', [
                'place_id' => $this->place->id,
                'photo' => UploadedFile::fake()->createWithContent('blurry.png', $tinyPng),
                'caption' => 'Blurry shot',
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/admin/gallery/{$badId}/reject", ['reason' => 'Image is out of focus.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Image is out of focus.');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/gallery')->assertOk()->assertJsonCount(1, 'data');

        // Visitor cannot delete contributor's photo
        $this->app['auth']->forgetGuards();
        $vToken = $this->visitor->createToken('v')->plainTextToken;
        $this->withToken($vToken)->deleteJson("/api/gallery/{$photoId}")->assertForbidden();
    }

    public function test_nearby_essential_services_uses_external_osm_data_and_handles_failures(): void
    {
        Http::fake([
            'https://overpass-api.de/api/interpreter' => Http::response([
                'elements' => [
                    [
                        'type' => 'node',
                        'id' => 101,
                        'lat' => 10.2890,
                        'lon' => 76.5710,
                        'tags' => [
                            'name' => 'Chalakudy General Hospital',
                            'amenity' => 'hospital',
                            'addr:city' => 'Chalakudy',
                            'phone' => '+91 480 2700000',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/essential-services?lat=10.2850&lng=76.5690&category=hospital&radius=5000')
            ->assertOk()
            ->assertJsonPath('data.source', 'openstreetmap')
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.services.0.name', 'Chalakudy General Hospital')
            ->assertJsonPath('data.services.0.is_verified_community_listing', false);

        // Invalid category rejected
        $this->getJson('/api/essential-services?lat=10.2850&lng=76.5690&category=invalid')
            ->assertStatus(422);
    }

    public function test_nearby_essential_services_returns_503_when_overpass_fails(): void
    {
        // External failure returns honest 503 (never fabricated fallback data)
        Http::fake([
            'https://overpass-api.de/api/interpreter' => Http::response([], 504),
        ]);

        $this->getJson('/api/essential-services?lat=10.9000&lng=76.9000&category=pharmacy&radius=3000')
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_reverse_geocode_resolves_kannur_district_accurately(): void
    {
        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Payyambalam, Kannur, Kerala, 670001, India',
                'address' => [
                    'suburb' => 'Payyambalam',
                    'state_district' => 'Kannur District',
                    'state' => 'Kerala',
                ],
            ], 200),
        ]);

        $this->getJson('/api/location/reverse-geocode?lat=11.8745&lng=75.3704')
            ->assertOk()
            ->assertJsonPath('data.district', 'Kannur')
            ->assertJsonPath('data.locality', 'Payyambalam')
            ->assertJsonPath('data.source', 'openstreetmap_nominatim');
    }

    public function test_event_photo_contribution_and_admin_association_update(): void
    {
        Storage::fake('public');
        $event = \App\Models\Event::create([
            'contributor_id' => $this->contributor->id,
            'title' => 'Kannur Beach Festival',
            'slug' => 'kannur-beach-festival',
            'description' => 'Coastal cultural gathering.',
            'district' => 'Kannur',
            'location_name' => 'Payyambalam Beach',
            'latitude' => 11.8698,
            'longitude' => 75.3532,
            'start_date' => now()->addDays(5)->toDateString(),
            'verification_status' => \App\Models\Event::STATUS_APPROVED,
            'verified_by' => $this->admin->id,
            'verified_at' => now(),
        ]);

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $cToken = $this->contributor->createToken('c')->plainTextToken;
        $aToken = $this->admin->createToken('a')->plainTextToken;

        $photoId = $this->withToken($cToken)
            ->post('/api/gallery', [
                'event_id' => $event->id,
                'contribution_type' => 'event',
                'photo' => UploadedFile::fake()->createWithContent('event.png', $tinyPng),
                'caption' => 'Stage lights at dusk',
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.contribution_type', 'event')
            ->assertJsonPath('data.event_id', $event->id)
            ->json('data.id');

        // Pending event photo must stay hidden from public gallery
        $this->getJson('/api/gallery')->assertOk()->assertJsonCount(0, 'data');

        // Admin approves -> now visible publicly with event metadata
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/admin/gallery/{$photoId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/gallery?contribution_type=event')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event.title', 'Kannur Beach Festival');

        // Admin can reassign association to a place
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->patchJson("/api/admin/gallery/{$photoId}", [
                'contribution_type' => 'business',
                'place_id' => $this->place->id,
                'event_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.contribution_type', 'business')
            ->assertJsonPath('data.place_id', $this->place->id);
    }
}
