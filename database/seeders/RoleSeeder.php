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
                'description' => 'Browse verified places, events, confirm visits, write reviews, save places, and plan trips.',
            ],
            [
                'name' => 'Local Contributor',
                'slug' => Role::CONTRIBUTOR,
                'description' => 'Submit and manage own hidden places, businesses, events, photos, and verification evidence.',
            ],
            [
                'name' => 'Moderator',
                'slug' => Role::MODERATOR,
                'description' => 'Review pending submissions, verify/reject/re-verify destinations, events, and moderate reviews.',
            ],
            [
                'name' => 'Administrator',
                'slug' => Role::ADMIN,
                'description' => 'Full platform administration including users, roles, categories, reports, and dashboard statistics.',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(['slug' => $role['slug']], $role);
        }
    }
}
