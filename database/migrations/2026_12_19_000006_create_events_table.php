<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contributor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('place_id')->nullable()->constrained('places')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();

            $table->string('title', 180);
            $table->string('slug', 191)->unique();
            $table->text('description');
            $table->string('district', 80);
            $table->string('location_name', 255);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('entry_fee', 10, 2)->nullable()->default(0);
            $table->string('contact_phone', 30)->nullable();
            $table->string('image_path')->nullable();

            $table->enum('verification_status', [
                'pending',
                'approved',
                'rejected',
                'requires_reverification',
            ])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->boolean('is_recommended')->default(false);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['verification_status', 'start_date']);
            $table->index(['district', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
