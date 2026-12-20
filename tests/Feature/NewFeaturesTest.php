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
            ->assertJsonPath('data.source', 'openstreetmap_overpass')
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.services.0.name', 'Chalakudy General Hospital')
            ->assertJsonPath('data.services.0.is_verified_community_listing', false);

        // Invalid category rejected
        $this->getJson('/api/essential-services?lat=10.2850&lng=76.5690&category=invalid')
            ->assertStatus(422);
    }

    public function test_nearby_essential_services_warns_without_fabricating_when_external_apis_fail(): void
    {
        // All external mirrors fail -> returns 0 fabricated entries and an honest warning
        Http::fake([
            'https://overpass-api.de/api/interpreter' => Http::response([], 504),
            'https://overpass.kumi.systems/api/interpreter' => Http::response([], 500),
            'https://lz4.overpass-api.de/api/interpreter' => Http::response([], 502),
            'https://nominatim.openstreetmap.org/search*' => Http::response([], 503),
        ]);

        $this->getJson('/api/essential-services?lat=10.9000&lng=76.9000&category=pharmacy&radius=3000')
            ->assertOk()
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.external_count', 0)
            ->assertJsonPath('data.external_warning', 'Live OpenStreetMap search is temporarily busy. Showing available saved listings.');
    }

    public function test_kerala_wide_districts_localities_and_turn_by_turn_steps(): void
    {
        $this->seed(\Database\Seeders\KeralaLocationsSeeder::class);

        $this->getJson('/api/locations/districts')
            ->assertOk()
            ->assertJsonPath('data.state', 'Kerala')
            ->assertJsonPath('data.total_districts', 14);

        $this->getJson('/api/locations/localities?district=Ernakulam')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Kochi', 'district' => 'Ernakulam']);

        $this->getJson('/api/locations/localities?q=payyannur')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Payyanur', 'district' => 'Kannur']);

        $cat = \App\Models\Category::firstOrFail();

        // Alias district filtering ('Calicut' -> 'Kozhikode') must not leak Kannur places
        Place::create([
            'contributor_id' => $this->contributor->id,
            'category_id' => $cat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'Kozhikode Sample Spot',
            'slug' => 'kozhikode-sample-spot',
            'description' => 'Real Kozhikode test entry.',
            'state' => 'Kerala',
            'district' => 'Kozhikode',
            'locality' => 'Beypore',
            'latitude' => 11.1676,
            'longitude' => 75.8058,
            'verification_status' => Place::STATUS_APPROVED,
        ]);

        $this->getJson('/api/places?district=Calicut')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.district', 'Kozhikode');

        $this->getJson('/api/places?district=Kollam')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Turn-by-turn steps via OSRM proxy
        Http::fake([
            'https://router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 12000,
                    'duration' => 900,
                    'geometry' => ['coordinates' => [[75.37, 11.87], [75.38, 11.88]]],
                    'legs' => [[
                        'distance' => 12000,
                        'duration' => 900,
                        'steps' => [[
                            'distance' => 500,
                            'duration' => 60,
                            'name' => 'NH 66',
                            'maneuver' => ['type' => 'turn', 'modifier' => 'left', 'location' => [75.37, 11.87]],
                        ]],
                    ]],
                ]],
            ], 200),
        ]);

        $this->postJson('/api/location/trip-route', [
            'waypoints' => [
                ['lat' => 11.8745, 'lng' => 75.3704],
                ['lat' => 11.9841, 'lng' => 75.6766],
            ],
            'steps' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.total_distance_km', 12)
            ->assertJsonPath('data.segments.0.steps.0.instruction', 'Turn left onto NH 66');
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

    public function test_trip_route_osrm_proxy_and_area_spelling_normalization(): void
    {
        // Area spelling Payyannur == Payyanur
        $cat = Category::where('slug', 'hospitals')->firstOrFail();
        Place::create([
            'contributor_id' => $this->admin->id,
            'category_id' => $cat->id,
            'listing_type' => Place::TYPE_BUSINESS,
            'name' => 'Payyanur Test Clinic',
            'slug' => 'payyanur-test-clinic',
            'short_description' => 'Sample medical clinic.',
            'description' => 'Sample medical clinic.',
            'district' => 'Kannur',
            'area' => 'payyanur',
            'locality' => 'Payyanur',
            'address' => 'Main Road, Payyanur',
            'latitude' => 12.1045,
            'longitude' => 75.2060,
            'verification_status' => Place::STATUS_APPROVED,
            'data_source' => 'external_osm',
            'external_source' => 'openstreetmap_nominatim',
            'external_id' => 'node-test-999',
        ]);

        $this->getJson('/api/places?area=payyannur')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.area', 'payyanur');

        $this->getJson('/api/places?q=Payyannur')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // OSRM route proxy (5km + 8km + 4km = 17km)
        Http::fake([
            'https://router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 17000,
                    'duration' => 1800,
                    'legs' => [
                        ['distance' => 5000, 'duration' => 600],
                        ['distance' => 8000, 'duration' => 780],
                        ['distance' => 4000, 'duration' => 420],
                    ],
                    'geometry' => [
                        'coordinates' => [[75.37, 11.87], [75.30, 11.95], [75.20, 12.10], [75.35, 12.27]],
                    ],
                ]],
            ], 200),
        ]);

        $this->postJson('/api/location/trip-route', [
            'waypoints' => [
                ['lat' => 11.87, 'lng' => 75.37],
                ['lat' => 11.95, 'lng' => 75.30],
                ['lat' => 12.10, 'lng' => 75.20],
                ['lat' => 12.27, 'lng' => 75.35],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.distance_type', 'road')
            ->assertJsonPath('data.total_distance_km', 17)
            ->assertJsonPath('data.segments.0.distance_km', 5)
            ->assertJsonPath('data.segments.1.distance_km', 8)
            ->assertJsonPath('data.segments.2.distance_km', 4);
    }
}
