<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class GeoSearchService
{
    /**
     * Compute Haversine distance in kilometers between two coordinate pairs.
     */
    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));

        return round($earthRadius * $c, 2);
    }

    /**
     * Apply nearby radius filter to a Place query (uses Haversine SQL on MySQL/MariaDB).
     */
    public function applyNearbyFilter(Builder $query, float $lat, float $lng, ?float $radiusKm = null): Builder
    {
        $driver = $query->getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $haversine = '(6371 * acos(least(1, greatest(-1, cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude))))))';

            $query->select('*')
                ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat]);

            if ($radiusKm !== null && $radiusKm > 0) {
                $query->whereRaw("{$haversine} <= ?", [$lat, $lng, $lat, $radiusKm]);
            }

            return $query;
        }

        // Bounding-box pre-filter for SQLite (used in automated tests where trig functions may be unavailable).
        if ($radiusKm !== null && $radiusKm > 0) {
            $latDelta = $radiusKm / 111.0;
            $lngDelta = $radiusKm / max(0.01, 111.0 * cos(deg2rad($lat)));

            $query->whereBetween('latitude', [$lat - $latDelta, $lat + $latDelta])
                ->whereBetween('longitude', [$lng - $lngDelta, $lng + $lngDelta]);
        }

        return $query;
    }

    /**
     * Attach exact distance_km property to a collection of models with latitude/longitude.
     */
    public function attachDistances(Collection $items, float $lat, float $lng): Collection
    {
        return $items->map(function ($item) use ($lat, $lng) {
            if ($item->latitude !== null && $item->longitude !== null) {
                $item->distance_km = $this->distanceKm($lat, $lng, (float) $item->latitude, (float) $item->longitude);
            }

            return $item;
        });
    }
}
