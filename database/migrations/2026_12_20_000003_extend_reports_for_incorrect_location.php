<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend the existing reports table to support Incorrect Location Reports
     * and standardize statuses to pending, under_review, resolved, rejected.
     */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->string('status', 30)->default('pending')->change();

            if (! Schema::hasColumn('reports', 'report_category')) {
                $table->string('report_category', 40)->default('content')->after('reportable_id');
                $table->index('report_category');
            }
            if (! Schema::hasColumn('reports', 'current_latitude')) {
                $table->decimal('current_latitude', 10, 7)->nullable()->after('description');
            }
            if (! Schema::hasColumn('reports', 'current_longitude')) {
                $table->decimal('current_longitude', 10, 7)->nullable()->after('current_latitude');
            }
            if (! Schema::hasColumn('reports', 'suggested_latitude')) {
                $table->decimal('suggested_latitude', 10, 7)->nullable()->after('current_longitude');
            }
            if (! Schema::hasColumn('reports', 'suggested_longitude')) {
                $table->decimal('suggested_longitude', 10, 7)->nullable()->after('suggested_latitude');
            }
            if (! Schema::hasColumn('reports', 'suggested_address')) {
                $table->string('suggested_address', 255)->nullable()->after('suggested_longitude');
            }
            if (! Schema::hasColumn('reports', 'evidence_image_path')) {
                $table->string('evidence_image_path', 255)->nullable()->after('suggested_address');
            }
            if (! Schema::hasColumn('reports', 'coordinates_applied')) {
                $table->boolean('coordinates_applied')->default(false)->after('evidence_image_path');
            }
        });

        // Normalize legacy status values without losing existing records.
        DB::table('reports')->where('status', 'open')->update(['status' => 'pending']);
        DB::table('reports')->where('status', 'reviewing')->update(['status' => 'under_review']);
        DB::table('reports')->where('status', 'dismissed')->update(['status' => 'rejected']);
    }

    public function down(): void
    {
        DB::table('reports')->where('status', 'pending')->update(['status' => 'open']);
        DB::table('reports')->where('status', 'under_review')->update(['status' => 'reviewing']);
        DB::table('reports')->where('status', 'rejected')->update(['status' => 'dismissed']);

        Schema::table('reports', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('reports', 'report_category') ? 'report_category' : null,
                Schema::hasColumn('reports', 'current_latitude') ? 'current_latitude' : null,
                Schema::hasColumn('reports', 'current_longitude') ? 'current_longitude' : null,
                Schema::hasColumn('reports', 'suggested_latitude') ? 'suggested_latitude' : null,
                Schema::hasColumn('reports', 'suggested_longitude') ? 'suggested_longitude' : null,
                Schema::hasColumn('reports', 'suggested_address') ? 'suggested_address' : null,
                Schema::hasColumn('reports', 'evidence_image_path') ? 'evidence_image_path' : null,
                Schema::hasColumn('reports', 'coordinates_applied') ? 'coordinates_applied' : null,
            ]);
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
