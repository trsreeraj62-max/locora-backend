<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Seeds four local development accounts (NEVER use these credentials in production).
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $roles = Role::pluck('id', 'slug');

        $accounts = [
            [
                'name' => 'Aarav Nair (Visitor)',
                'email' => 'visitor@locora.test',
                'password' => 'Visitor@123',
                'role_id' => $roles[Role::VISITOR],
                'phone' => '+91 98470 00001',
                'district' => 'Ernakulam',
                'bio' => 'Travel enthusiast exploring quiet corners of Kerala.',
                'status' => 'active',
            ],
            [
                'name' => 'Meera Menon (Contributor)',
                'email' => 'contributor@locora.test',
                'password' => 'Contributor@123',
                'role_id' => $roles[Role::CONTRIBUTOR],
                'phone' => '+91 98470 00002',
                'district' => 'Idukki',
                'bio' => 'Local guide documenting waterfalls, trails, and authentic eateries.',
                'status' => 'active',
            ],
            [
                'name' => 'Karthik Varma (Moderator)',
                'email' => 'moderator@locora.test',
                'password' => 'Moderator@123',
                'role_id' => $roles[Role::MODERATOR],
                'phone' => '+91 98470 00003',
                'district' => 'Thrissur',
                'bio' => 'Community verifier ensuring accurate location details and safety info.',
                'status' => 'active',
            ],
            [
                'name' => 'LOCORA Admin',
                'email' => 'admin@locora.test',
                'password' => 'Admin@123',
                'role_id' => $roles[Role::ADMIN],
                'phone' => '+91 98470 00004',
                'district' => 'Thiruvananthapuram',
                'bio' => 'Platform administrator for Hidden Kerala / LOCORA.',
                'status' => 'active',
            ],
        ];

        foreach ($accounts as $account) {
            User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'role_id' => $account['role_id'],
                    'phone' => $account['phone'],
                    'district' => $account['district'],
                    'bio' => $account['bio'],
                    'status' => $account['status'],
                    'password' => Hash::make($account['password']),
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
