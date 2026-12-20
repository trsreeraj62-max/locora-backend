<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_health_endpoint_reports_three_roles_only(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'LOCORA API is working!',
                'roles' => ['visitor', 'contributor', 'admin'],
            ]);

        $this->assertEquals(3, Role::count());
        $this->assertFalse(Role::where('slug', 'moderator')->exists());
    }

    public function test_user_can_register_login_access_me_and_logout(): void
    {
        $registerResponse = $this->postJson('/api/auth/register', [
            'name' => 'Test Explorer',
            'email' => 'explorer@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'role' => 'contributor',
            'declaration_accepted' => true,
            'district' => 'Kannur',
        ]);

        $registerResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'explorer@example.com')
            ->assertJsonPath('data.user.role.slug', 'contributor')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertDatabaseHas('declaration_acceptances', [
            'user_id' => $registerResponse->json('data.user.id'),
            'role_at_acceptance' => 'contributor',
            'accepted' => true,
        ]);

        $token = $registerResponse->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'explorer@example.com');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_public_registration_rejects_admin_and_moderator_roles(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Bad Actor Admin',
            'email' => 'hacker1@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'declaration_accepted' => true,
            'role' => 'admin',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->postJson('/api/auth/register', [
            'name' => 'Bad Actor Mod',
            'email' => 'hacker2@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'declaration_accepted' => true,
            'role' => 'moderator',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->postJson('/api/auth/register', [
            'name' => 'No Consent',
            'email' => 'noconsent@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'role' => 'visitor',
            'declaration_accepted' => false,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['declaration_accepted']);
    }

    public function test_declaration_endpoint_returns_title_and_points(): void
    {
        $this->getJson('/api/declaration')
            ->assertOk()
            ->assertJsonPath('data.title', 'LOCORA – User Safety, Responsibility and Participation Declaration')
            ->assertJsonStructure(['data' => ['version', 'title', 'checkbox_label', 'points']]);
    }

    public function test_visitor_and_contributor_cannot_access_admin_endpoints_and_moderator_routes_removed(): void
    {
        $visitorRole = Role::where('slug', Role::VISITOR)->firstOrFail();
        $contributorRole = Role::where('slug', Role::CONTRIBUTOR)->firstOrFail();

        $visitor = User::create([
            'role_id' => $visitorRole->id,
            'name' => 'Visitor User',
            'email' => 'v@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $contributor = User::create([
            'role_id' => $contributorRole->id,
            'name' => 'Contributor User',
            'email' => 'c@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $vToken = $visitor->createToken('test')->plainTextToken;
        $this->withToken($vToken)->getJson('/api/contributions')->assertForbidden();
        $this->withToken($vToken)->getJson('/api/admin/submissions')->assertForbidden();
        $this->withToken($vToken)->getJson('/api/admin/dashboard')->assertForbidden();
        $this->withToken($vToken)->getJson('/api/admin/location-reports')->assertForbidden();
        $this->withToken($vToken)->getJson('/api/admin/gallery')->assertForbidden();
        $this->withToken($vToken)->getJson('/api/users')->assertForbidden();

        // Deprecated moderator endpoints must no longer exist
        $this->withToken($vToken)->getJson('/api/moderator/submissions')->assertNotFound();

        $this->app['auth']->forgetGuards();
        $cToken = $contributor->createToken('test')->plainTextToken;
        $this->withToken($cToken)->getJson('/api/admin/submissions')->assertForbidden();
        $this->withToken($cToken)->getJson('/api/admin/dashboard')->assertForbidden();
        $this->withToken($cToken)->getJson('/api/admin/location-reports')->assertForbidden();
        $this->withToken($cToken)->getJson('/api/admin/gallery')->assertForbidden();
    }

    public function test_admin_cannot_assign_deprecated_moderator_role(): void
    {
        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();
        $visitorRole = Role::where('slug', Role::VISITOR)->firstOrFail();

        $admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin User',
            'email' => 'admin-role@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $visitor = User::create([
            'role_id' => $visitorRole->id,
            'name' => 'Target User',
            'email' => 'target@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $aToken = $admin->createToken('a')->plainTextToken;
        $this->withToken($aToken)
            ->patchJson("/api/admin/users/{$visitor->id}/role", ['role' => 'moderator'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['role']);
    }

    public function test_suspended_user_cannot_log_in(): void
    {
        $role = Role::where('slug', Role::VISITOR)->firstOrFail();
        User::create([
            'role_id' => $role->id,
            'name' => 'Suspended User',
            'email' => 'suspended@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'suspended',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'suspended@example.com',
            'password' => 'Secret1234',
        ])->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_profile_and_password_update(): void
    {
        $role = Role::where('slug', Role::VISITOR)->firstOrFail();
        $user = User::create([
            'role_id' => $role->id,
            'name' => 'Old Name',
            'email' => 'profile@example.com',
            'password' => Hash::make('OldPass123'),
            'status' => 'active',
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/profile', [
                'name' => 'New Name',
                'district' => 'Wayanad',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.district', 'Wayanad');

        $this->withToken($token)
            ->putJson('/api/profile/password', [
                'current_password' => 'OldPass123',
                'password' => 'NewPass456',
                'password_confirmation' => 'NewPass456',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
