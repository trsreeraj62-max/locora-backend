<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('locations')) {
            Schema::create('locations', function (Blueprint $table) {
                $table->id();
                $table->string('state', 80)->default('Kerala')->index();
                $table->string('district', 80)->index();
                $table->string('name', 120);
                $table->string('slug', 140)->index();
                $table->json('aliases')->nullable();
                $table->string('local_body_type', 40)->nullable()->index(); // corporation | municipality | grama_panchayat | town | locality | village | unknown
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('source', 60)->default('official_hierarchy');
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();

                $table->unique(['state', 'district', 'slug'], 'locations_state_district_slug_unique');
            });
        }

        Schema::table('places', function (Blueprint $table) {
            if (! Schema::hasColumn('places', 'state')) {
                $table->string('state', 80)->default('Kerala')->after('description')->index();
            }
            if (! Schema::hasColumn('places', 'local_body_type')) {
                $table->string('local_body_type', 40)->nullable()->after('locality');
            }
            if (! Schema::hasColumn('places', 'location_id')) {
                $table->foreignId('location_id')->nullable()->after('district')->constrained('locations')->nullOnDelete();
            }
        });

        // Ensure all existing rows have state = 'Kerala'
        DB::table('places')->whereNull('state')->update(['state' => 'Kerala']);
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            if (Schema::hasColumn('places', 'location_id')) {
                $table->dropConstrainedForeignId('location_id');
            }
            if (Schema::hasColumn('places', 'local_body_type')) {
                $table->dropColumn('local_body_type');
            }
            if (Schema::hasColumn('places', 'state')) {
                $table->dropColumn('state');
            }
        });

        Schema::dropIfExists('locations');
    }
};
