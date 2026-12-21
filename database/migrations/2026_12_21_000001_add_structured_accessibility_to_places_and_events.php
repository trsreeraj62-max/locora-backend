<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $addAccessibilityColumns = function (Blueprint $table) {
            $table->string('accessibility_level', 20)->default('not_sure')->index();
            $table->string('wheelchair_ramp', 20)->default('not_sure');
            $table->string('wheelchair_lift', 20)->default('not_sure');
            $table->string('accessible_toilet', 20)->default('not_sure');
            $table->string('accessible_parking', 20)->default('not_sure');
            $table->string('step_free_entrance', 20)->default('not_sure');
            $table->string('accessible_seating', 20)->default('not_sure');
            $table->text('accessibility_notes')->nullable();
            $table->string('accessibility_verification_status', 24)->default('unverified')->index();
            $table->text('accessibility_verification_notes')->nullable();
            $table->foreignId('accessibility_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accessibility_verified_at')->nullable();
        };

        if (! Schema::hasColumn('places', 'accessibility_level')) {
            Schema::table('places', $addAccessibilityColumns);
        }

        if (! Schema::hasColumn('events', 'accessibility_level')) {
            Schema::table('events', $addAccessibilityColumns);
        }
    }

    public function down(): void
    {
        $cols = [
            'accessibility_level',
            'wheelchair_ramp',
            'wheelchair_lift',
            'accessible_toilet',
            'accessible_parking',
            'step_free_entrance',
            'accessible_seating',
            'accessibility_notes',
            'accessibility_verification_status',
            'accessibility_verification_notes',
            'accessibility_verified_by',
            'accessibility_verified_at',
        ];

        if (Schema::hasColumn('places', 'accessibility_level')) {
            Schema::table('places', function (Blueprint $table) use ($cols) {
                $table->dropConstrainedForeignId('accessibility_verified_by');
                $table->dropColumn(array_values(array_diff($cols, ['accessibility_verified_by'])));
            });
        }

        if (Schema::hasColumn('events', 'accessibility_level')) {
            Schema::table('events', function (Blueprint $table) use ($cols) {
                $table->dropConstrainedForeignId('accessibility_verified_by');
                $table->dropColumn(array_values(array_diff($cols, ['accessibility_verified_by'])));
            });
        }
    }
};
