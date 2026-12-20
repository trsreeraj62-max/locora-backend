<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    use HasFactory;

    public const TYPE_CORPORATION = 'corporation';
    public const TYPE_MUNICIPALITY = 'municipality';
    public const TYPE_GRAMA_PANCHAYAT = 'grama_panchayat';
    public const TYPE_TOWN = 'town';
    public const TYPE_LOCALITY = 'locality';
    public const TYPE_VILLAGE = 'village';

    public const KERALA_DISTRICTS = [
        'Kasaragod',
        'Kannur',
        'Wayanad',
        'Kozhikode',
        'Malappuram',
        'Palakkad',
        'Thrissur',
        'Ernakulam',
        'Idukki',
        'Kottayam',
        'Alappuzha',
        'Pathanamthitta',
        'Kollam',
        'Thiruvananthapuram',
    ];

    protected $fillable = [
        'state',
        'district',
        'name',
        'slug',
        'aliases',
        'local_body_type',
        'latitude',
        'longitude',
        'source',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'latitude' => 'float',
            'longitude' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }

    public function getLocalBodyLabelAttribute(): string
    {
        return match ($this->local_body_type) {
            self::TYPE_CORPORATION => 'Municipal Corporation',
            self::TYPE_MUNICIPALITY => 'Municipality',
            self::TYPE_GRAMA_PANCHAYAT => 'Grama Panchayat',
            self::TYPE_TOWN => 'Town',
            self::TYPE_VILLAGE => 'Village',
            self::TYPE_LOCALITY => 'Locality',
            default => 'Area',
        };
    }
}
