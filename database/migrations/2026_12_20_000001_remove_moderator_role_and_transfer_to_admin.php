<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Safely transfer Moderator responsibilities to Administrator and remove
     * the Moderator role row without deleting users or historical audit records.
     */
    public function up(): void
    {
        // 1. Extend verification_records with admin_id and action while keeping legacy moderator_id intact.
        Schema::table('verification_records', function (Blueprint $table) {
            if (! Schema::hasColumn('verification_records', 'admin_id')) {
                $table->foreignId('admin_id')
                    ->nullable()
                    ->after('verifiable_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('verification_records', 'action')) {
                $table->string('action', 60)
                    ->nullable()
                    ->after('admin_id');
            }
        });

        // Make legacy moderator_id nullable so new admin audit records do not need to populate it.
        if (Schema::hasColumn('verification_records', 'moderator_id')) {
            Schema::table('verification_records', function (Blueprint $table) {
                $table->unsignedBigInteger('moderator_id')->nullable()->change();
            });

            // Backfill admin_id from moderator_id for every existing verification record.
            DB::table('verification_records')
                ->whereNull('admin_id')
                ->whereNotNull('moderator_id')
                ->update([
                    'admin_id' => DB::raw('moderator_id'),
                ]);
        }

        // Backfill action from new_status where empty.
        DB::table('verification_records')
            ->whereNull('action')
            ->update([
                'action' => DB::raw('new_status'),
            ]);

        // 2. Ensure the Administrator role exists, reassign any Moderator users to Administrator,
        //    then remove the Moderator role row cleanly.
        $moderatorRole = DB::table('roles')->where('slug', 'moderator')->first();
        if ($moderatorRole) {
            $adminRole = DB::table('roles')->where('slug', 'admin')->first();

            if (! $adminRole) {
                $adminRoleId = DB::table('roles')->insertGetId([
                    'name' => 'Administrator',
                    'slug' => 'admin',
                    'description' => 'Full platform authority including verification, moderation, reporting, users, and settings.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $adminRoleId = $adminRole->id;
            }

            // Reassign existing users who held moderator role to admin (preserving their accounts & history).
            DB::table('users')
                ->where('role_id', $moderatorRole->id)
                ->update([
                    'role_id' => $adminRoleId,
                    'updated_at' => now(),
                ]);

            // Remove the deprecated moderator role definition.
            DB::table('roles')->where('id', $moderatorRole->id)->delete();
        }
    }

    public function down(): void
    {
        // Recreate moderator role definition if rolling back.
        if (! DB::table('roles')->where('slug', 'moderator')->exists()) {
            DB::table('roles')->insert([
                'name' => 'Moderator',
                'slug' => 'moderator',
                'description' => 'Restored during rollback.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('verification_records', function (Blueprint $table) {
            if (Schema::hasColumn('verification_records', 'admin_id')) {
                $table->dropConstrainedForeignId('admin_id');
            }
            if (Schema::hasColumn('verification_records', 'action')) {
                $table->dropColumn('action');
            }
        });
    }
};
