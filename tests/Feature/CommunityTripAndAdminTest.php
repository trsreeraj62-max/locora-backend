<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Event;
use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommunityTripAndAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $visitor;
    private User $contributor;
    private User $admin;
    private Place $place;
    private Place $placeTwo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CategorySeeder::class]);

        $visitorRole = Role::where('slug', Role::VISITOR)->firstOrFail();
        $contributorRole = Role::where('slug', Role::CONTRIBUTOR)->firstOrFail();
        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();
        $cat = Category::where('slug', 'viewpoints')->firstOrFail();

        $this->visitor = User::create([
            'role_id' => $visitorRole->id,
            'name' => 'Visitor User',
            'email' => 'vis@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->contributor = User::create([
            'role_id' => $contributorRole->id,
            'name' => 'Contributor User',
            'email' => 'con@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin User',
            'email' => 'adm@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->place = Place::create([
            'contributor_id' => $this->contributor->id,
            'category_id' => $cat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'Sunrise Ridge',
            'slug' => 'sunrise-ridge',
            'description' => 'Calm sunrise viewpoint.',
            'district' => 'Idukki',
            'latitude' => 10.0758,
            'longitude' => 77.2225,
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => now(),
        ]);

        $this->placeTwo = Place::create([
            'contributor_id' => $this->contributor->id,
            'category_id' => $cat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'Misty Valley Point',
            'slug' => 'misty-valley-point',
            'description' => 'Quiet evening lookout.',
            'district' => 'Idukki',
            'latitude' => 10.1050,
            'longitude' => 77.2500,
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => now(),
        ]);
    }

    public function test_visits_and_reviews_workflow(): void
    {
        $vToken = $this->visitor->createToken('v')->plainTextToken;

        // Confirm visit once; duplicate should return 409
        $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/visits", ['notes' => 'Morning trek'])
            ->assertCreated();

        $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/visits")
            ->assertStatus(409);

        // Add review and verify place metrics update
        $reviewResp = $this->withToken($vToken)
            ->postJson("/api/places/{$this->place->id}/reviews", [
                'rating' => 5,
                'title' => 'Amazing view',
                'comment' => 'Crystal clear morning above the clouds.',
            ])
            ->assertCreated();

        $reviewId = $reviewResp->json('data.id');
        $this->place->refresh();
        $this->assertEquals(5.0, $this->place->avg_rating);
        $this->assertEquals(1, $this->place->reviews_count);
        $this->assertEquals(1, $this->place->visits_count);

        // Update review
        $this->withToken($vToken)
            ->putJson("/api/reviews/{$reviewId}", ['rating' => 4])
            ->assertOk();

        $this->place->refresh();
        $this->assertEquals(4.0, $this->place->avg_rating);

        // Delete review
        $this->withToken($vToken)
            ->deleteJson("/api/reviews/{$reviewId}")
            ->assertOk();

        $this->place->refresh();
        $this->assertEquals(0, $this->place->reviews_count);
    }

    public function test_saved_places_and_trip_planner_export(): void
    {
        $vToken = $this->visitor->createToken('v')->plainTextToken;

        // Save place
        $this->withToken($vToken)
            ->postJson('/api/saved-places', ['place_id' => $this->place->id])
            ->assertCreated();

        $this->withToken($vToken)
            ->getJson('/api/saved-places')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Create trip, add two stops, reorder, export
        $tripId = $this->withToken($vToken)
            ->postJson('/api/trips', [
                'title' => 'Idukki Weekend',
                'start_date' => Carbon::today()->addDays(5)->toDateString(),
                'end_date' => Carbon::today()->addDays(6)->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->withToken($vToken)
            ->postJson("/api/trips/{$tripId}/places", ['place_id' => $this->place->id, 'day_number' => 1])
            ->assertCreated();

        $this->withToken($vToken)
            ->postJson("/api/trips/{$tripId}/places", ['place_id' => $this->placeTwo->id, 'day_number' => 1])
            ->assertCreated();

        $this->withToken($vToken)
            ->patchJson("/api/trips/{$tripId}/places/reorder", [
                'items' => [
                    ['place_id' => $this->placeTwo->id, 'day_number' => 1, 'visit_order' => 1],
                    ['place_id' => $this->place->id, 'day_number' => 1, 'visit_order' => 2],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.destinations.0.place_id', $this->placeTwo->id);

        $this->withToken($vToken)
            ->getJson("/api/trips/{$tripId}/export")
            ->assertOk()
            ->assertJsonPath('data.trip.total_stops', 2)
            ->assertJsonCount(1, 'data.days');

        // Remove saved place
        $this->withToken($vToken)
            ->deleteJson("/api/saved-places/{$this->place->id}")
            ->assertOk();
    }

    public function test_events_reports_and_admin_dashboard(): void
    {
        $cToken = $this->contributor->createToken('c')->plainTextToken;
        $aToken = $this->admin->createToken('a')->plainTextToken;
        $vToken = $this->visitor->createToken('v')->plainTextToken;

        $eventId = $this->withToken($cToken)
            ->postJson('/api/events', [
                'title' => 'Ridge Meetup',
                'description' => 'Community sunrise gathering.',
                'district' => 'Idukki',
                'location_name' => 'Base Camp',
                'start_date' => Carbon::today()->addDays(7)->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/moderator/events/{$eventId}/approve", ['is_recommended' => true])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/events?status=upcoming&recommended=true')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Visitor reports a place; admin resolves it
        $this->app['auth']->forgetGuards();
        $reportId = $this->withToken($vToken)
            ->postJson('/api/reports', [
                'reportable_type' => 'place',
                'reportable_id' => $this->place->id,
                'reason' => 'Outdated opening hours',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->patchJson("/api/admin/reports/{$reportId}", ['status' => 'resolved', 'admin_notes' => 'Updated timings.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        $this->withToken($aToken)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.users.total', 3)
            ->assertJsonPath('data.places.approved', 2)
            ->assertJsonPath('data.events.approved', 1)
            ->assertJsonPath('data.reports.resolved', 1);
    }
}
