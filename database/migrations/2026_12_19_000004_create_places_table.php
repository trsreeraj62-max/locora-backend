<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contributor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->enum('listing_type', ['place', 'business'])->default('place');

            $table->string('name', 180);
            $table->string('slug', 191)->unique();
            $table->text('description');
            $table->string('district', 80);
            $table->string('address', 255)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            $table->decimal('entry_fee', 10, 2)->nullable()->default(0);
            $table->string('opening_hours', 255)->nullable();
            $table->json('facilities')->nullable();
            $table->string('best_time_to_visit', 120)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email', 150)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('price_range', 50)->nullable();

            $table->enum('verification_status', [
                'pending',
                'approved',
                'rejected',
                'requires_reverification',
            ])->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();

            $table->decimal('avg_rating', 3, 2)->default(0);
            $table->unsignedInteger('reviews_count')->default(0);
            $table->unsignedInteger('visits_count')->default(0);
            $table->unsignedInteger('saves_count')->default(0);
            $table->boolean('is_featured')->default(false);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['verification_status', 'listing_type']);
            $table->index(['district', 'category_id']);
            $table->index(['latitude', 'longitude']);
            $table->index('avg_rating');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
