<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence', function (Blueprint $table) {
            $table->id();
            $table->morphs('verifiable');
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->enum('type', ['photo', 'document', 'link', 'note'])->default('photo');
            $table->string('file_path')->nullable();
            $table->string('url', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('submitted_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence');
    }
};
