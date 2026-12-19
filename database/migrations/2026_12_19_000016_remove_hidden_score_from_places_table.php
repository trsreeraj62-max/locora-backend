<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('places', 'hidden_score')) {
            Schema::table('places', function (Blueprint $table) {
                $table->dropIndex(['hidden_score']);
                $table->dropColumn('hidden_score');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('places', 'hidden_score')) {
            Schema::table('places', function (Blueprint $table) {
                $table->decimal('hidden_score', 5, 2)->default(0)->after('saves_count');
                $table->index('hidden_score');
            });
        }
    }
};
