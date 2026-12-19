<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlacesAndVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $contributor;
    private User $otherContributor;
    private User $moderator;
    private Category $waterfallCategory;
    private Category $foodCategory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CategorySeeder::class]);

        $contributorRole = Role::where('slug', Role::CONTRIBUTOR)->firstOrFail();
        $moderatorRole = Role::where('slug', Role::MODERATOR)->firstOrFail();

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

        $this->moderator = User::create([
            'role_id' => $moderatorRole->id,
            'name' => 'Moderator One',
            'email' => 'mod@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->waterfallCategory = Category::where('slug', 'waterfalls')->firstOrFail();
        $this->foodCategory = Category::where('slug', 'food-shops')->firstOrFail();
    }

    public function test_submission_moderation_and_public_visibility_workflow(): void
    {
        $cToken = $this->contributor->createToken('c')->plainTextToken;
        $mToken = $this->moderator->createToken('m')->plainTextToken;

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
            ->assertJsonPath('data.verification_status', 'pending');

        $placeId = $createPlace->json('data.id');

        // 2. Contributor submits a business inside places table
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

        // 5. Moderator views pending submissions and approves
        $this->app['auth']->forgetGuards();
        $this->withToken($mToken)
            ->getJson('/api/moderator/submissions?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($mToken)
            ->postJson("/api/moderator/submissions/{$placeId}/approve", ['notes' => 'Verified on map.'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'approved');

        // 6. Now public places & map endpoints show the approved place
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/places?district=Idukki&sort=rating')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Secret Forest Falls');

        $this->getJson('/api/places/map?lat=10.0889&lng=77.0595&radius=10')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 7. Verification history & contributor notification were recorded
        $this->app['auth']->forgetGuards();
        $this->withToken($mToken)
            ->getJson("/api/moderator/submissions/{$placeId}/history")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->app['auth']->forgetGuards();
        $this->withToken($cToken)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        // 8. Moderator rejects with reason
        $this->app['auth']->forgetGuards();
        $this->withToken($mToken)
            ->postJson("/api/moderator/submissions/{$placeId}/reverify", ['reason' => 'Confirm monsoon access'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'requires_reverification');
    }
}
