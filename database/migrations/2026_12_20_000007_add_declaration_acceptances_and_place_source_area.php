<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 1. Create declaration_acceptances table to securely audit acceptance of the
     *    LOCORA User Safety, Responsibility and Participation Declaration.
     * 2. Extend places with area (kannur|payyanur|cherupuzha within district=Kannur)
     *    and explicit source tracking (external_osm vs community vs admin_verified).
     */
    public function up(): void
    {
        if (! Schema::hasTable('declaration_acceptances')) {
            Schema::create('declaration_acceptances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('declaration_version', 32);
                $table->boolean('accepted')->default(false);
                $table->timestamp('accepted_at');
                $table->string('role_at_acceptance', 40);
                $table->timestamps();

                $table->index(['user_id', 'declaration_version']);
            });
        }

        Schema::table('places', function (Blueprint $table) {
            if (! Schema::hasColumn('places', 'area')) {
                $table->string('area', 40)->nullable()->after('district');
                $table->index('area');
            }
            if (! Schema::hasColumn('places', 'data_source')) {
                $table->string('data_source', 40)->default('contributor_submitted')->after('verification_status');
                $table->index('data_source');
            }
            if (! Schema::hasColumn('places', 'external_source')) {
                $table->string('external_source', 60)->nullable()->after('data_source');
            }
            if (! Schema::hasColumn('places', 'external_id')) {
                $table->string('external_id', 120)->nullable()->after('external_source');
                $table->unique(['external_source', 'external_id'], 'places_external_unique');
            }
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            if (Schema::hasColumn('places', 'external_id')) {
                $table->dropUnique('places_external_unique');
                $table->dropColumn('external_id');
            }
            if (Schema::hasColumn('places', 'external_source')) {
                $table->dropColumn('external_source');
            }
            if (Schema::hasColumn('places', 'data_source')) {
                $table->dropColumn('data_source');
            }
            if (Schema::hasColumn('places', 'area')) {
                $table->dropColumn('area');
            }
        });

        Schema::dropIfExists('declaration_acceptances');
    }
};
