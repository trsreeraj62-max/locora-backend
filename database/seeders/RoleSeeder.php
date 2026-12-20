<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Visitor',
                'slug' => Role::VISITOR,
                'description' => 'Browse verified places, events, community gallery, nearby services, save places, write reviews, confirm visits, and plan trips.',
            ],
            [
                'name' => 'Local Contributor',
                'slug' => Role::CONTRIBUTOR,
                'description' => 'Submit places, businesses, events (up to 3 photos per submission), gallery photos, respond to admin correction requests, and report incorrect locations.',
            ],
            [
                'name' => 'Administrator',
                'slug' => Role::ADMIN,
                'description' => 'Full platform authority including submission verification, re-verification, content/location report moderation, gallery approval, user management, analytics, and settings.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['slug' => $role['slug']], $role);
        }
    }
}
