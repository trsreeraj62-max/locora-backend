<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Place extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVERIFICATION = 'requires_reverification';

    public const TYPE_PLACE = 'place';
    public const TYPE_BUSINESS = 'business';

    protected $fillable = [
        'contributor_id',
        'category_id',
        'listing_type',
        'name',
        'slug',
        'description',
        'district',
        'address',
        'latitude',
        'longitude',
        'entry_fee',
        'opening_hours',
        'facilities',
        'best_time_to_visit',
        'contact_phone',
        'contact_email',
        'website',
        'price_range',
        'verification_status',
        'rejection_reason',
        'verified_by',
        'verified_at',
        'avg_rating',
        'reviews_count',
        'visits_count',
        'saves_count',
        'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'entry_fee' => 'float',
            'facilities' => 'array',
            'verified_at' => 'datetime',
            'avg_rating' => 'float',
            'reviews_count' => 'integer',
            'visits_count' => 'integer',
            'saves_count' => 'integer',
            'is_featured' => 'boolean',
        ];
    }

    public function contributor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contributor_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(PlaceImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function publishedReviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('status', 'published');
    }

    public function visitConfirmations(): HasMany
    {
        return $this->hasMany(VisitConfirmation::class);
    }

    public function savedBy(): HasMany
    {
        return $this->hasMany(SavedPlace::class);
    }

    public function tripPlaces(): HasMany
    {
        return $this->hasMany(TripPlace::class);
    }

    public function verificationRecords(): MorphMany
    {
        return $this->morphMany(VerificationRecord::class, 'verifiable')->latest();
    }

    public function evidence(): MorphMany
    {
        return $this->morphMany(Evidence::class, 'verifiable')->latest();
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable')->latest();
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('verification_status', self::STATUS_APPROVED);
    }

    /**
     * Recalculate and save cached rating, review count, visit count, and save count.
     */
    public function refreshStats(): self
    {
        $ratingStats = $this->reviews()
            ->where('status', 'published')
            ->selectRaw('COALESCE(AVG(rating), 0) as avg_rating, COUNT(*) as reviews_count')
            ->first();

        $this->avg_rating = round((float) ($ratingStats->avg_rating ?? 0), 2);
        $this->reviews_count = (int) ($ratingStats->reviews_count ?? 0);
        $this->visits_count = $this->visitConfirmations()->count();
        $this->saves_count = $this->savedBy()->count();
        $this->save();

        return $this;
    }
}
