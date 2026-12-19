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

    public function test_health_endpoint_works(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'LOCORA API is working!',
            ]);
    }

    public function test_user_can_register_login_access_me_and_logout(): void
    {
        $registerResponse = $this->postJson('/api/auth/register', [
            'name' => 'Test Explorer',
            'email' => 'explorer@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'role' => 'contributor',
            'district' => 'Idukki',
        ]);

        $registerResponse->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'explorer@example.com')
            ->assertJsonPath('data.user.role.slug', 'contributor')
            ->assertJsonPath('data.token_type', 'Bearer');

        $token = $registerResponse->json('data.token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'explorer@example.com');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        // Clear cached auth guard between requests in the same test lifecycle.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_public_registration_rejects_admin_or_moderator_role(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Bad Actor',
            'email' => 'hacker@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'role' => 'admin',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['role']);
    }

    public function test_visitor_cannot_access_contributor_moderator_or_admin_endpoints(): void
    {
        $visitorRole = Role::where('slug', Role::VISITOR)->firstOrFail();
        $visitor = User::create([
            'role_id' => $visitorRole->id,
            'name' => 'Visitor User',
            'email' => 'v@example.com',
            'password' => Hash::make('Secret1234'),
            'status' => 'active',
        ]);

        $token = $visitor->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/contributions')->assertForbidden();
        $this->withToken($token)->getJson('/api/moderator/submissions')->assertForbidden();
        $this->withToken($token)->getJson('/api/admin/dashboard')->assertForbidden();
        $this->withToken($token)->getJson('/api/users')->assertForbidden();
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
