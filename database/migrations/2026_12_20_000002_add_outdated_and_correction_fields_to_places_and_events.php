<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow the full five-status verification lifecycle (pending, approved/verified,
     * requires_reverification/needs re-check, outdated, rejected) plus correction request
     * notes and contributor responses on places and events.
     */
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->string('verification_status', 40)->default('pending')->change();

            if (! Schema::hasColumn('places', 'correction_notes')) {
                $table->text('correction_notes')->nullable()->after('rejection_reason');
            }
            if (! Schema::hasColumn('places', 'contributor_response')) {
                $table->text('contributor_response')->nullable()->after('correction_notes');
            }
            if (! Schema::hasColumn('places', 'last_checked_at')) {
                $table->timestamp('last_checked_at')->nullable()->after('verified_at');
            }
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('verification_status', 40)->default('pending')->change();

            if (! Schema::hasColumn('events', 'correction_notes')) {
                $table->text('correction_notes')->nullable()->after('rejection_reason');
            }
            if (! Schema::hasColumn('events', 'contributor_response')) {
                $table->text('contributor_response')->nullable()->after('correction_notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('places', 'correction_notes') ? 'correction_notes' : null,
                Schema::hasColumn('places', 'contributor_response') ? 'contributor_response' : null,
                Schema::hasColumn('places', 'last_checked_at') ? 'last_checked_at' : null,
            ]);
            if ($columns) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('events', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('events', 'correction_notes') ? 'correction_notes' : null,
                Schema::hasColumn('events', 'contributor_response') ? 'contributor_response' : null,
            ]);
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
