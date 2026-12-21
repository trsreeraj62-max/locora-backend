<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVERIFICATION = 'requires_reverification';
    public const STATUS_OUTDATED = 'outdated';

    protected $fillable = [
        'contributor_id',
        'place_id',
        'category_id',
        'title',
        'slug',
        'description',
        'district',
        'location_name',
        'latitude',
        'longitude',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'entry_fee',
        'contact_phone',
        'image_path',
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
        'verification_status',
        'rejection_reason',
        'correction_notes',
        'contributor_response',
        'verified_by',
        'verified_at',
        'is_recommended',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'entry_fee' => 'float',
            'verified_at' => 'datetime',
            'accessibility_verified_at' => 'datetime',
            'is_recommended' => 'boolean',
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

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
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

    public function getTimelineStatusAttribute(): string
    {
        $today = Carbon::today();
        $start = Carbon::parse($this->start_date);
        $end = $this->end_date ? Carbon::parse($this->end_date) : $start;

        if ($end->lt($today)) {
            return 'past';
        }

        if ($start->gt($today)) {
            return 'upcoming';
        }

        return 'ongoing';
    }
}
