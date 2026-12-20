<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Report extends Model
{
    use HasFactory;

    public const CATEGORY_CONTENT = 'content';
    public const CATEGORY_INCORRECT_LOCATION = 'incorrect_location';
    public const CATEGORY_PHOTO = 'photo';

    public const STATUS_PENDING = 'pending';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'reporter_id',
        'reportable_type',
        'reportable_id',
        'report_category',
        'reason',
        'description',
        'current_latitude',
        'current_longitude',
        'suggested_latitude',
        'suggested_longitude',
        'suggested_address',
        'evidence_image_path',
        'coordinates_applied',
        'status',
        'handled_by',
        'admin_notes',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'current_latitude' => 'float',
            'current_longitude' => 'float',
            'suggested_latitude' => 'float',
            'suggested_longitude' => 'float',
            'coordinates_applied' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }
}
