<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend existing place_images table to power the Community Photo Gallery
     * with Administrator approval/rejection workflow and attribution metadata.
     */
    public function up(): void
    {
        Schema::table('place_images', function (Blueprint $table) {
            if (! Schema::hasColumn('place_images', 'status')) {
                $table->string('status', 30)->default('approved')->after('sort_order');
                $table->index('status');
            }
            if (! Schema::hasColumn('place_images', 'source')) {
                $table->string('source', 30)->default('submission')->after('status');
                $table->index('source');
            }
            if (! Schema::hasColumn('place_images', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('source');
            }
            if (! Schema::hasColumn('place_images', 'reviewed_by')) {
                $table->foreignId('reviewed_by')
                    ->nullable()
                    ->after('rejection_reason')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('place_images', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('place_images', function (Blueprint $table) {
            if (Schema::hasColumn('place_images', 'reviewed_by')) {
                $table->dropConstrainedForeignId('reviewed_by');
            }
            $columns = array_filter([
                Schema::hasColumn('place_images', 'status') ? 'status' : null,
                Schema::hasColumn('place_images', 'source') ? 'source' : null,
                Schema::hasColumn('place_images', 'rejection_reason') ? 'rejection_reason' : null,
                Schema::hasColumn('place_images', 'reviewed_at') ? 'reviewed_at' : null,
            ]);
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
