<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripPlace extends Model
{
    use HasFactory;

    protected $fillable = [
        'trip_id',
        'place_id',
        'day_number',
        'visit_order',
        'planned_time',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'day_number' => 'integer',
            'visit_order' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
