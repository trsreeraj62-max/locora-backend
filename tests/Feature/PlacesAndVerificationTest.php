<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Place;
use App\Models\Role;
use App\Models\User;
use App\Services\OpeningHoursService;
use Carbon\Carbon;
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

        $weeklyHours = [
            'monday' => ['status' => 'open', 'sessions' => [['open' => '08:00', 'close' => '17:00']]],
            'tuesday' => ['status' => 'closed', 'sessions' => []],
            'wednesday' => ['status' => '24_hours', 'sessions' => []],
            'thursday' => ['status' => 'open', 'sessions' => [['open' => '06:00', 'close' => '11:00'], ['open' => '15:00', 'close' => '19:00']]],
            'friday' => ['status' => 'open', 'sessions' => [['open' => '08:00', 'close' => '17:00']]],
            'saturday' => ['status' => 'open', 'sessions' => [['open' => '08:00', 'close' => '18:00']]],
            'sunday' => ['status' => 'open', 'sessions' => [['open' => '08:00', 'close' => '18:00']]],
        ];

        // 1. Contributor submits a complete structured place
        $createPlace = $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $this->waterfallCategory->id,
            'listing_type' => 'place',
            'name' => 'Secret Forest Falls',
            'short_description' => 'Quiet hidden cascade with clear rock pool.',
            'description' => 'Quiet hidden cascade with clear pool accessible via a forest trail.',
            'district' => 'Idukki',
            'locality' => 'Munnar',
            'address' => 'Forest Checkpost Road, Munnar',
            'postal_code' => '685612',
            'latitude' => 10.0889,
            'longitude' => 77.0595,
            'entry_fee_type' => 'paid',
            'entry_fee' => 25,
            'hours_status' => 'known',
            'weekly_hours' => $weeklyHours,
            'visit_duration' => '1-2 hours',
            'accessibility' => 'Moderate uneven trail steps.',
            'parking_info' => 'Paid roadside lot near gate',
            'facilities' => ['Parking', 'Trail'],
            'suitable_activities' => ['Photography', 'Nature walk'],
            'visitor_instructions' => 'Carry drinking water and avoid slippery rocks.',
            'category_details' => [
                'seasonal_availability' => 'Best post-monsoon (Sep-Jan)',
                'safety_instructions' => 'No swimming during heavy rain.',
            ],
        ]);

        $createPlace->assertCreated()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.verification_label', 'Pending')
            ->assertJsonPath('data.entry_fee_type', 'paid')
            ->assertJsonPath('data.entry_fee', 25)
            ->assertJsonPath('data.hours_status', 'known')
            ->assertJsonPath('data.locality', 'Munnar')
            ->assertJsonPath('data.postal_code', '685612')
            ->assertJsonPath('data.open_status.timezone', 'Asia/Kolkata');

        $placeId = $createPlace->json('data.id');

        // 2. Contributor submits a business with unknown hours & unknown fee (never invented!)
        $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $this->foodCategory->id,
            'listing_type' => 'business',
            'name' => 'Misty Chaya Kada',
            'short_description' => 'Hot pazhampori and fresh tea near the trailhead.',
            'district' => 'Idukki',
            'locality' => 'Rajamala',
            'address' => 'Near Trailhead Gate, Rajamala',
            'latitude' => 10.0900,
            'longitude' => 77.0600,
            'entry_fee_type' => 'unknown',
            'hours_status' => 'unknown',
            'price_range' => '₹30 - ₹100',
        ])->assertCreated()
            ->assertJsonPath('data.listing_type', 'business')
            ->assertJsonPath('data.entry_fee_type', 'unknown')
            ->assertJsonPath('data.entry_fee', null)
            ->assertJsonPath('data.hours_status', 'unknown')
            ->assertJsonPath('data.open_status.status', 'unknown')
            ->assertJsonPath('data.open_status.label', 'Hours not available');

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

        // 6. Admin approves
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->getJson('/api/admin/submissions?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($aToken)
            ->postJson("/api/admin/submissions/{$placeId}/approve", ['notes' => 'Verified on map by admin.'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.verification_label', 'Verified')
            ->assertJsonPath('data.data_source', 'admin_verified');

        // 7. Public endpoints now return the verified destination
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/places?district=Idukki&sort=rating')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Secret Forest Falls');

        // 8. Editing verified place triggers requires_reverification for non-admin
        $this->app['auth']->forgetGuards();
        $this->withToken($cToken)
            ->putJson("/api/places/{$placeId}", ['visit_duration' => '2-3 hours'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'requires_reverification')
            ->assertJsonPath('data.visit_duration', '2-3 hours');

        // 9. Admin marks outdated & refreshes freshness
        $this->app['auth']->forgetGuards();
        $this->withToken($aToken)
            ->postJson("/api/admin/submissions/{$placeId}/outdated", ['reason' => 'Over 12 months old'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'outdated');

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

    public function test_invalid_opening_hours_and_paid_fee_validation(): void
    {
        $cToken = $this->contributor->createToken('c')->plainTextToken;

        // Paid entry without positive amount fails
        $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $this->waterfallCategory->id,
            'name' => 'Paid Validation Test',
            'short_description' => 'Testing paid fee amount validation rule.',
            'district' => 'Kannur',
            'locality' => 'Payyambalam',
            'address' => 'Beach Road, Kannur',
            'latitude' => 11.87,
            'longitude' => 75.36,
            'entry_fee_type' => 'paid',
            'entry_fee' => 0,
        ])->assertStatus(422)->assertJsonValidationErrors(['entry_fee']);

        // Identical open and close time fails
        $this->withToken($cToken)->postJson('/api/places', [
            'category_id' => $this->waterfallCategory->id,
            'name' => 'Hours Validation Test',
            'short_description' => 'Testing identical open and close times.',
            'district' => 'Kannur',
            'locality' => 'Payyambalam',
            'address' => 'Beach Road, Kannur',
            'latitude' => 11.87,
            'longitude' => 75.36,
            'hours_status' => 'known',
            'weekly_hours' => [
                'monday' => ['status' => 'open', 'sessions' => [['open' => '09:00', 'close' => '09:00']]],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors(['weekly_hours']);
    }

    public function test_opening_hours_service_handles_sessions_closed_24h_and_overnight_ist(): void
    {
        $svc = app(OpeningHoursService::class);

        $hours = [
            'monday' => ['status' => 'open', 'sessions' => [['open' => '09:00', 'close' => '12:00'], ['open' => '16:00', 'close' => '21:00']]],
            'tuesday' => ['status' => 'closed', 'sessions' => []],
            'wednesday' => ['status' => '24_hours', 'sessions' => []],
            'friday' => ['status' => 'open', 'sessions' => [['open' => '18:00', 'close' => '02:00']]],
        ];

        // Unknown returns unknown
        $this->assertSame('unknown', $svc->computeStatus('unknown', $hours)['status']);

        // Monday 10:30 IST -> open
        $this->assertSame('open', $svc->computeStatus('known', $hours, Carbon::create(2026, 12, 21, 10, 30, 0, 'Asia/Kolkata'))['status']);
        // Monday 14:00 IST -> closed between sessions
        $this->assertSame('closed', $svc->computeStatus('known', $hours, Carbon::create(2026, 12, 21, 14, 0, 0, 'Asia/Kolkata'))['status']);
        // Tuesday -> closed
        $this->assertSame('closed', $svc->computeStatus('known', $hours, Carbon::create(2026, 12, 22, 11, 0, 0, 'Asia/Kolkata'))['status']);
        // Wednesday -> 24 hours open
        $this->assertSame('open', $svc->computeStatus('known', $hours, Carbon::create(2026, 12, 23, 3, 0, 0, 'Asia/Kolkata'))['status']);
        // Saturday 01:15 IST -> still open from Friday 18:00-02:00 overnight session!
        $this->assertSame('open', $svc->computeStatus('known', $hours, Carbon::create(2026, 12, 26, 1, 15, 0, 'Asia/Kolkata'))['status']);
        // Saturday 02:30 IST -> closed after Friday overnight session ends
        $this->assertSame('unknown', $svc->computeStatus('known', $hours, Carbon::create(2026, 12, 26, 2, 30, 0, 'Asia/Kolkata'))['status']);
    }

    public function test_max_three_photos_enforced_per_submission(): void
    {
        Storage::fake('public');
        $cToken = $this->contributor->createToken('c')->plainTextToken;
        $tiny = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $fourPhotos = [
            UploadedFile::fake()->createWithContent('a.png', $tiny),
            UploadedFile::fake()->createWithContent('b.png', $tiny),
            UploadedFile::fake()->createWithContent('c.png', $tiny),
            UploadedFile::fake()->createWithContent('d.png', $tiny),
        ];

        $this->withToken($cToken)
            ->post('/api/places', [
                'category_id' => $this->waterfallCategory->id,
                'name' => 'Four Photo Attempt',
                'short_description' => 'Testing maximum three photo upload limit.',
                'district' => 'Idukki',
                'locality' => 'Munnar',
                'address' => 'Main Road, Munnar',
                'latitude' => 10.1,
                'longitude' => 77.1,
                'images' => $fourPhotos,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['images']);
    }
}
