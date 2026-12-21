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
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LocoraImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private User $visitor;
    private User $contributor;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, CategorySeeder::class]);

        $visitorRole = Role::where('slug', Role::VISITOR)->firstOrFail();
        $contributorRole = Role::where('slug', Role::CONTRIBUTOR)->firstOrFail();
        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();

        $this->visitor = User::create([
            'role_id' => $visitorRole->id,
            'name' => 'Test Visitor',
            'email' => 'v@test.local',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->contributor = User::create([
            'role_id' => $contributorRole->id,
            'name' => 'Test Contributor',
            'email' => 'c@test.local',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $this->admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Test Admin',
            'email' => 'a@test.local',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);
    }

    public function test_72_hour_session_expiry_and_non_extending_tokens(): void
    {
        $login = $this->postJson('/api/auth/login', [
            'email' => $this->visitor->email,
            'password' => 'Secret1234',
        ])->assertOk();

        $login->assertJsonPath('data.session_duration_hours', 72);
        $token = $login->json('data.token');
        $expiresAt = Carbon::parse($login->json('data.expires_at'));
        $this->assertTrue($expiresAt->between(now()->addHours(71), now()->addHours(73)));

        // Calling /me before expiry succeeds and does NOT extend expiry
        $me = $this->withToken($token)->getJson('/api/auth/me')->assertOk();
        $meExpiry = Carbon::parse($me->json('meta.expires_at'));
        $this->assertEquals($expiresAt->timestamp, $meExpiry->timestamp);

        // Simulate 73 hours passing (past 72-hour maximum session)
        $tokenModel = PersonalAccessToken::findToken($token);
        $this->assertNotNull($tokenModel);
        $tokenModel->forceFill([
            'created_at' => now()->subHours(73),
            'expires_at' => now()->subHour(),
        ])->save();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertStatus(401)
            ->assertJsonPath('code', 'session_expired')
            ->assertJsonPath('message', 'Your session has expired. Please log in again.');

        // Expired token must be deleted from DB
        $this->assertNull(PersonalAccessToken::find($tokenModel->id));
    }

    public function test_admin_publishes_directly_while_contributor_starts_pending(): void
    {
        $cat = Category::where('slug', 'parking-facilities')->firstOrFail();
        $aToken = $this->admin->createToken('a', ['*'], now()->addHours(72))->plainTextToken;
        $cToken = $this->contributor->createToken('c', ['*'], now()->addHours(72))->plainTextToken;

        // Admin creates a place -> immediately approved & visible publicly
        $adminPlace = $this->withToken($aToken)->postJson('/api/places', [
            'category_id' => $cat->id,
            'listing_type' => 'business',
            'name' => 'Admin Vehicle Parking Hub',
            'short_description' => 'Official municipal car and bike parking lot.',
            'district' => 'Kannur',
            'locality' => 'Cherupuzha',
            'address' => 'Main Town Road, Cherupuzha',
            'latitude' => 12.267,
            'longitude' => 75.362,
        ])->assertCreated()
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.data_source', 'admin_verified');

        // Contributor creates a place -> pending & hidden publicly
        $this->app['auth']->forgetGuards();
        $contribPlace = $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $cat->id,
            'listing_type' => 'business',
            'name' => 'Contributor Parking Lot',
            'short_description' => 'Community submitted vehicle parking area.',
            'district' => 'Kannur',
            'locality' => 'Talap',
            'address' => 'Talap Junction, Kannur',
            'latitude' => 11.874,
            'longitude' => 75.370,
        ])->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending');

        // Public listing sees ONLY admin's directly published place
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/places')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $adminPlace->json('data.id'));

        // Admin creates an event -> immediately approved
        $this->app['auth']->forgetGuards();
        $adminEvent = $this->withToken($aToken)->postJson('/api/events', [
            'title' => 'Admin Cultural Fair',
            'description' => 'Direct published cultural event.',
            'district' => 'Kannur',
            'location_name' => 'Town Square',
            'start_date' => Carbon::today()->addDays(5)->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.verification_status', 'approved');

        // Contributor creates an event -> pending
        $this->app['auth']->forgetGuards();
        $contribEvent = $this->withToken($cToken)->postJson('/api/events', [
            'title' => 'Contributor Meetup',
            'description' => 'Pending community meetup.',
            'district' => 'Kannur',
            'location_name' => 'Beach Park',
            'start_date' => Carbon::today()->addDays(9)->toDateString(),
        ])->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending');

        // Public events see ONLY admin event
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $adminEvent->json('data.id'));

        // Admin can request correction on contributor event & audit log captures all actions
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/admin/events/{$contribEvent->json('data.id')}/request-correction", [
                'reason' => 'Please confirm exact meeting time.',
            ])->assertOk()
            ->assertJsonPath('data.correction_notes', 'Please confirm exact meeting time.');

        $audit = $this->withToken($aToken)
            ->getJson('/api/admin/audit-logs?per_page=10')
            ->assertOk();
        $this->assertGreaterThanOrEqual(3, count($audit->json('data')));
    }

    public function test_live_admin_dashboard_returns_accurate_db_analytics(): void
    {
        $waterfallCat = Category::where('slug', 'waterfalls')->firstOrFail();
        $parkingCat = Category::where('slug', 'parking-facilities')->firstOrFail();
        $aToken = $this->admin->createToken('a', ['*'], now()->addHours(72))->plainTextToken;

        Place::create([
            'contributor_id' => $this->admin->id,
            'category_id' => $waterfallCat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'Old Month Falls',
            'slug' => 'old-month-falls',
            'description' => 'Verified last month.',
            'district' => 'Kannur',
            'latitude' => 11.9,
            'longitude' => 75.4,
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => Carbon::create(2026, 11, 10),
        ]);

        Place::create([
            'contributor_id' => $this->admin->id,
            'category_id' => $waterfallCat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'This Month Falls A',
            'slug' => 'this-month-falls-a',
            'description' => 'Verified this month.',
            'district' => 'Idukki',
            'latitude' => 10.1,
            'longitude' => 77.1,
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => Carbon::create(2026, 12, 5),
        ]);

        Place::create([
            'contributor_id' => $this->admin->id,
            'category_id' => $parkingCat->id,
            'listing_type' => Place::TYPE_BUSINESS,
            'name' => 'This Month Parking',
            'slug' => 'this-month-parking',
            'description' => 'Verified vehicle parking.',
            'district' => 'Ernakulam',
            'latitude' => 9.96,
            'longitude' => 76.24,
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => Carbon::create(2026, 12, 12),
        ]);

        Place::create([
            'contributor_id' => $this->contributor->id,
            'category_id' => $waterfallCat->id,
            'listing_type' => Place::TYPE_PLACE,
            'name' => 'Pending Spot',
            'slug' => 'pending-spot',
            'description' => 'Awaiting review.',
            'district' => 'Wayanad',
            'latitude' => 11.6,
            'longitude' => 76.1,
            'verification_status' => Place::STATUS_PENDING,
        ]);

        $res = $this->withToken($aToken)
            ->getJson('/api/admin/dashboard')
            ->assertOk();

        $res->assertJsonPath('data.places.total', 4)
            ->assertJsonPath('data.places.approved', 3)
            ->assertJsonPath('data.places.pending', 1)
            ->assertJsonPath('data.users.visitors', 1)
            ->assertJsonPath('data.users.contributors', 1)
            ->assertJsonMissingPath('data.users.admins')
            ->assertJsonMissingPath('data.users.total')
            ->assertJsonMissingPath('data.events')
            ->assertJsonMissingPath('data.gallery')
            ->assertJsonMissingPath('data.reports')
            ->assertJsonPath('data.monthly_growth.percent', 100)
            ->assertJsonPath('data.category_total_active', 3);

        $this->assertNotEmpty($res->json('data.last_updated'));
    }

    public function test_essential_services_facility_filters_do_not_treat_missing_as_available(): void
    {
        Http::fake(['*' => Http::response(['elements' => []], 200)]);

        $hospitalCat = Category::where('slug', 'hospitals')->firstOrFail();

        // Hospital with missing hours, accessibility, and parking
        Place::create([
            'contributor_id' => $this->admin->id,
            'category_id' => $hospitalCat->id,
            'listing_type' => Place::TYPE_BUSINESS,
            'name' => 'Unknown Info Hospital',
            'slug' => 'unknown-info-hospital',
            'description' => 'No verified hours or accessibility.',
            'district' => 'Kannur',
            'latitude' => 11.874,
            'longitude' => 75.370,
            'hours_status' => 'unknown',
            'facilities' => ['Parking Nearby'],
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => now(),
        ]);

        // Hospital with verified 24h hours, wheelchair access, and free parking
        Place::create([
            'contributor_id' => $this->admin->id,
            'category_id' => $hospitalCat->id,
            'listing_type' => Place::TYPE_BUSINESS,
            'name' => 'Verified Accessible Hospital',
            'slug' => 'verified-accessible-hospital',
            'description' => 'All facilities verified.',
            'district' => 'Kannur',
            'latitude' => 11.875,
            'longitude' => 75.371,
            'hours_status' => 'known',
            'weekly_hours' => [
                strtolower(now()->setTimezone('Asia/Kolkata')->format('l')) => ['status' => '24_hours', 'sessions' => []],
            ],
            'accessibility' => 'Wheelchair ramp and elevator access',
            'parking_info' => 'Free parking for visitors',
            'facilities' => ['Free Parking', 'Wheelchair Accessible'],
            'verification_status' => Place::STATUS_APPROVED,
            'verified_at' => now(),
        ]);

        // Without filters: both returned in Entire Selected District scope
        $this->getJson('/api/essential-services?category=hospital&district=Kannur&scope=district')
            ->assertOk()
            ->assertJsonPath('data.count', 2);

        // With all 3 strict filters: ONLY the verified hospital is returned
        $this->getJson('/api/essential-services?category=hospital&district=Kannur&scope=district&open_now=1&wheelchair=1&free_parking=1')
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.services.0.name', 'Verified Accessible Hospital')
            ->assertJsonPath('data.services.0.wheelchair_accessible', true)
            ->assertJsonPath('data.services.0.free_parking', true);
    }

    public function test_accessibility_submission_filters_and_admin_verification(): void
    {
        $cat = Category::where('slug', 'waterfalls')->firstOrFail();
        $cToken = $this->contributor->createToken('c', ['*'], now()->addHours(72))->plainTextToken;
        $aToken = $this->admin->createToken('a', ['*'], now()->addHours(72))->plainTextToken;
        $vToken = $this->visitor->createToken('v', ['*'], now()->addHours(72))->plainTextToken;

        // Contributor cannot tamper accessibility_verification_status to 'verified'
        $placeRes = $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $cat->id,
            'name' => 'Accessible Falls Test',
            'short_description' => 'Scenic waterfall with paved viewing ramp.',
            'district' => 'Kannur',
            'locality' => 'Cherupuzha',
            'address' => 'Hill Road, Cherupuzha',
            'latitude' => 12.267,
            'longitude' => 75.362,
            'accessibility_level' => 'yes',
            'wheelchair_ramp' => 'yes',
            'wheelchair_lift' => 'no',
            'accessible_toilet' => 'yes',
            'accessible_parking' => 'yes',
            'step_free_entrance' => 'yes',
            'accessible_seating' => 'not_sure',
            'accessibility_notes' => 'Smooth ramp from parking bay.',
            'accessibility_verification_status' => 'verified',
        ])->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.accessibility_details.level', 'yes')
            ->assertJsonPath('data.accessibility_details.ramp', 'yes')
            ->assertJsonPath('data.accessibility_details.verification_status', 'unverified');

        $placeId = $placeRes->json('data.id');

        // Visitor cannot submit places or verify accessibility
        $this->app['auth']->forgetGuards();
        $this->withToken($vToken)->postJson('/api/places', [])->assertForbidden();
        $this->withToken($vToken)
            ->patchJson("/api/admin/places/{$placeId}/accessibility", ['accessibility_verification_status' => 'verified'])
            ->assertForbidden();

        // Admin approves place and verifies accessibility
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)->postJson("/api/admin/submissions/{$placeId}/approve")->assertOk();
        $this->withToken($aToken)
            ->patchJson("/api/admin/places/{$placeId}/accessibility", [
                'accessibility_verification_status' => 'verified',
                'accessibility_verification_notes' => 'Confirmed ramp and toilet on site.',
            ])->assertOk()
            ->assertJsonPath('data.accessibility_details.verification_status', 'verified')
            ->assertJsonPath('data.accessibility_details.verification_notes', 'Confirmed ramp and toilet on site.');

        // Public accessibility filters match accurately
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/places?wheelchair_accessible=1&ramp_available=1&accessible_toilet=1&accessible_parking=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $placeId);

        $this->getJson('/api/places?lift_available=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Removed reverse-geocode endpoint returns 404
        $this->getJson('/api/location/reverse-geocode?lat=11.8745&lng=75.3704')
            ->assertNotFound();
    }
}
