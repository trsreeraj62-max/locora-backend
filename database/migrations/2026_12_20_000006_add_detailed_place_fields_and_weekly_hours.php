<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add structured place information, 7-day weekly opening hours, explicit
     * entry-fee type (free/paid/unknown), and category-specific details without
     * altering or deleting any existing place records.
     */
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            if (! Schema::hasColumn('places', 'short_description')) {
                $table->string('short_description', 300)->nullable()->after('slug');
            }
            if (! Schema::hasColumn('places', 'locality')) {
                $table->string('locality', 120)->nullable()->after('district');
            }
            if (! Schema::hasColumn('places', 'postal_code')) {
                $table->string('postal_code', 20)->nullable()->after('address');
            }
            if (! Schema::hasColumn('places', 'entry_fee_type')) {
                $table->string('entry_fee_type', 20)->default('unknown')->after('entry_fee');
            }
            if (! Schema::hasColumn('places', 'hours_status')) {
                $table->string('hours_status', 20)->default('unknown')->after('opening_hours');
            }
            if (! Schema::hasColumn('places', 'weekly_hours')) {
                $table->json('weekly_hours')->nullable()->after('hours_status');
            }
            if (! Schema::hasColumn('places', 'visit_duration')) {
                $table->string('visit_duration', 100)->nullable()->after('best_time_to_visit');
            }
            if (! Schema::hasColumn('places', 'accessibility')) {
                $table->text('accessibility')->nullable()->after('visit_duration');
            }
            if (! Schema::hasColumn('places', 'parking_info')) {
                $table->string('parking_info', 255)->nullable()->after('accessibility');
            }
            if (! Schema::hasColumn('places', 'suitable_activities')) {
                $table->json('suitable_activities')->nullable()->after('facilities');
            }
            if (! Schema::hasColumn('places', 'visitor_instructions')) {
                $table->text('visitor_instructions')->nullable()->after('suitable_activities');
            }
            if (! Schema::hasColumn('places', 'additional_info')) {
                $table->text('additional_info')->nullable()->after('visitor_instructions');
            }
            if (! Schema::hasColumn('places', 'category_details')) {
                $table->json('category_details')->nullable()->after('additional_info');
            }
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $cols = array_filter([
                'short_description',
                'locality',
                'postal_code',
                'entry_fee_type',
                'hours_status',
                'weekly_hours',
                'visit_duration',
                'accessibility',
                'parking_info',
                'suitable_activities',
                'visitor_instructions',
                'additional_info',
                'category_details',
            ], fn ($c) => Schema::hasColumn('places', $c));

            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
