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
    public const STATUS_OUTDATED = 'outdated';

    public const MAX_SUBMISSION_PHOTOS = 3;

    public const TYPE_PLACE = 'place';
    public const TYPE_BUSINESS = 'business';

    protected $fillable = [
        'contributor_id',
        'category_id',
        'listing_type',
        'name',
        'slug',
        'short_description',
        'description',
        'state',
        'district',
        'location_id',
        'area',
        'locality',
        'local_body_type',
        'address',
        'postal_code',
        'latitude',
        'longitude',
        'entry_fee',
        'entry_fee_type',
        'opening_hours',
        'hours_status',
        'weekly_hours',
        'facilities',
        'suitable_activities',
        'visitor_instructions',
        'additional_info',
        'category_details',
        'best_time_to_visit',
        'visit_duration',
        'accessibility',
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
        'parking_info',
        'contact_phone',
        'contact_email',
        'website',
        'price_range',
        'verification_status',
        'data_source',
        'external_source',
        'external_id',
        'rejection_reason',
        'correction_notes',
        'contributor_response',
        'verified_by',
        'verified_at',
        'last_checked_at',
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
            'weekly_hours' => 'array',
            'suitable_activities' => 'array',
            'category_details' => 'array',
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'accessibility_verified_at' => 'datetime',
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

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(PlaceImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function approvedImages(): HasMany
    {
        return $this->hasMany(PlaceImage::class)
            ->where('status', PlaceImage::STATUS_APPROVED)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order');
    }

    public function locationReports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable')
            ->where('report_category', Report::CATEGORY_INCORRECT_LOCATION)
            ->latest();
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

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->whereIn('verification_status', [
            self::STATUS_APPROVED,
            self::STATUS_REVERIFICATION,
            self::STATUS_OUTDATED,
        ]);
    }

    public function getVerificationLabelAttribute(): string
    {
        return match ($this->verification_status) {
            self::STATUS_APPROVED => 'Verified',
            self::STATUS_REVERIFICATION => 'Needs Re-check',
            self::STATUS_OUTDATED => 'Outdated',
            self::STATUS_REJECTED => 'Rejected',
            default => 'Pending',
        };
    }

    /**
     * Evaluate age-based freshness rules:
     * - After 6 months since verified_at -> Needs Re-check (requires_reverification)
     * - After 12 months since verified_at -> Outdated (outdated)
     */
    public function evaluateFreshnessStatus(): string
    {
        if (! $this->verified_at || ! in_array($this->verification_status, [
            self::STATUS_APPROVED,
            self::STATUS_REVERIFICATION,
            self::STATUS_OUTDATED,
        ], true)) {
            return $this->verification_status;
        }

        $months = $this->verified_at->diffInMonths(now());
        if ($months >= 12) {
            return self::STATUS_OUTDATED;
        }
        if ($months >= 6) {
            return self::STATUS_REVERIFICATION;
        }

        return $this->verification_status;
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
