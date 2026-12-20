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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlacesAndVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $contributor;
    private User $otherContributor;
    private User $admin;
    private Category $waterfallCategory;
    private Category $foodCategory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CategorySeeder::class]);

        $contributorRole = Role::where('slug', Role::CONTRIBUTOR)->firstOrFail();
        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();

        $this->contributor = User::create([
            'role_id' => $contributorRole->id,
            'name' => 'Contributor One',
            'email' => 'c1@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->otherContributor = User::create([
            'role_id' => $contributorRole->id,
            'name' => 'Contributor Two',
            'email' => 'c2@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin One',
            'email' => 'admin@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->waterfallCategory = Category::where('slug', 'waterfalls')->firstOrFail();
        $this->foodCategory = Category::where('slug', 'food-shops')->firstOrFail();
    }

    public function test_admin_verification_correction_freshness_and_audit_trail_workflow(): void
    {
        $cToken = $this->contributor->createToken('c')->plainTextToken;
        $aToken = $this->admin->createToken('a')->plainTextToken;

        // 1. Contributor submits a place
        $createPlace = $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $this->waterfallCategory->id,
            'listing_type' => 'place',
            'name' => 'Secret Forest Falls',
            'description' => 'Quiet hidden cascade with clear pool.',
            'district' => 'Idukki',
            'latitude' => 10.0889,
            'longitude' => 77.0595,
            'entry_fee' => 25,
            'facilities' => ['Parking', 'Trail'],
        ]);

        $createPlace->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.verification_label', 'Pending');

        $placeId = $createPlace->json('data.id');

        // 2. Contributor submits a business
        $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $this->foodCategory->id,
            'listing_type' => 'business',
            'name' => 'Misty Chaya Kada',
            'description' => 'Hot pazhampori and fresh tea near the trailhead.',
            'district' => 'Idukki',
            'latitude' => 10.0900,
            'longitude' => 77.0600,
            'price_range' => '₹30 - ₹100',
        ])->assertCreated()
            ->assertJsonPath('data.listing_type', 'business');

        // 3. Public listing does not show pending submissions
        $this->getJson('/api/places')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // 4. Other contributor cannot edit someone else's place
        $otherToken = $this->otherContributor->createToken('o')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)
            ->putJson("/api/places/{$placeId}", ['name' => 'Hijacked Name'])
            ->assertForbidden();

        // 5. Admin requests corrections and contributor responds
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/admin/submissions/{$placeId}/request-correction", [
                'reason' => 'Please clarify trailhead parking landmark.',
            ])
            ->assertOk()
            ->assertJsonPath('data.correction_notes', 'Please clarify trailhead parking landmark.');

        $this->app['auth']->forgetGuards();
        $this->withToken($cToken)
            ->postJson("/api/contributions/{$placeId}/respond-correction", [
                'response' => 'Parking is 100m before the forest checkpost on the left.',
            ])
            ->assertOk()
            ->assertJsonPath('data.contributor_response', 'Parking is 100m before the forest checkpost on the left.');

        // 6. Admin views pending submissions and approves
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->getJson('/api/admin/submissions?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($aToken)
            ->postJson("/api/admin/submissions/{$placeId}/approve", ['notes' => 'Verified on map by admin.'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.verification_label', 'Verified');

        // 7. Public endpoints now return the verified destination
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/places?district=Idukki&sort=rating')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Secret Forest Falls');

        $this->getJson('/api/places/map?lat=10.0889&lng=77.0595&radius=10')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 8. Admin audit history records admin_id and actions
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->getJson("/api/admin/submissions/{$placeId}/history")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.admin.id', $this->admin->id);

        // 9. Admin marks Needs Re-check and Outdated
        $this->withToken($aToken)
            ->postJson("/api/admin/submissions/{$placeId}/reverify", ['reason' => 'Confirm monsoon access'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'requires_reverification')
            ->assertJsonPath('data.verification_label', 'Needs Re-check');

        $this->withToken($aToken)
            ->postJson("/api/admin/submissions/{$placeId}/outdated", ['reason' => 'Over 12 months old'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'outdated')
            ->assertJsonPath('data.verification_label', 'Outdated');

        // 10. Automatic 6-month / 12-month freshness check endpoint
        $place = Place::findOrFail($placeId);
        $place->update(['verification_status' => Place::STATUS_APPROVED, 'verified_at' => now()->subMonths(7)]);

        $this->withToken($aToken)
            ->postJson('/api/admin/verification/refresh-freshness')
            ->assertOk()
            ->assertJsonPath('data.marked_needs_recheck', 1);

        $place->update(['verification_status' => Place::STATUS_APPROVED, 'verified_at' => now()->subMonths(13)]);
        $this->withToken($aToken)
            ->postJson('/api/admin/verification/refresh-freshness')
            ->assertOk()
            ->assertJsonPath('data.marked_outdated', 1);
    }

    public function test_max_three_photos_enforced_per_submission(): void
    {
        Storage::fake('public');
        $cToken = $this->contributor->createToken('c')->plainTextToken;

        $fourPhotos = [
            UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            UploadedFile::fake()->createWithContent('b.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            UploadedFile::fake()->createWithContent('c.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
            UploadedFile::fake()->createWithContent('d.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')),
        ];

        $this->withToken($cToken)
            ->post('/api/places', [
                'category_id' => $this->waterfallCategory->id,
                'name' => 'Four Photo Attempt',
                'description' => 'Testing maximum three photo upload limit.',
                'district' => 'Idukki',
                'latitude' => 10.1,
                'longitude' => 77.1,
                'images' => $fourPhotos,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['images']);
    }
}
