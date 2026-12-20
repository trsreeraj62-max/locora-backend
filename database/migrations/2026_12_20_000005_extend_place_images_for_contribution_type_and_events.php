<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend place_images safely so community gallery photographs can be associated
     * with a destination/place, business, OR event, and record their contribution type.
     */
    public function up(): void
    {
        Schema::table('place_images', function (Blueprint $table) {
            // Make place_id nullable so event-only photographs do not require a fake place ID.
            $table->unsignedBigInteger('place_id')->nullable()->change();

            if (! Schema::hasColumn('place_images', 'event_id')) {
                $table->foreignId('event_id')
                    ->nullable()
                    ->after('place_id')
                    ->constrained('events')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('place_images', 'contribution_type')) {
                $table->string('contribution_type', 40)
                    ->default('place')
                    ->after('source');
                $table->index('contribution_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('place_images', function (Blueprint $table) {
            if (Schema::hasColumn('place_images', 'event_id')) {
                $table->dropConstrainedForeignId('event_id');
            }
            if (Schema::hasColumn('place_images', 'contribution_type')) {
                $table->dropColumn('contribution_type');
            }
        });
    }
};
