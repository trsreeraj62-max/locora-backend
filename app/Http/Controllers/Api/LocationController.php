<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reverse-geocodes precise browser GPS coordinates into accurate administrative
 * district, town/locality, and display name using OpenStreetMap Nominatim.
 * Never fabricates or substitutes a default district.
 */
class LocationController extends Controller
{
    public function reverseGeocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];

        // Round to 3 decimals (~110m) to balance accuracy & Nominatim rate limits.
        $cacheKey = sprintf('nominatim_rev:%0.3f:%0.3f', $lat, $lng);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Location resolved successfully.');
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Discovery-Platform/2.0 (Educational Local Discovery App)',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $lat,
                    'lon' => $lng,
                    'zoom' => 14,
                    'addressdetails' => 1,
                ]);
        } catch (\Throwable $e) {
            return $this->errorResponse(
                'Unable to identify the district name for your coordinates right now. Your GPS coordinates are still active.',
                503
            );
        }

        if (! $response->successful()) {
            return $this->errorResponse(
                'Location lookup service is temporarily unavailable. Your GPS coordinates are still active.',
                503
            );
        }

        $body = $response->json();
        $addr = is_array($body['address'] ?? null) ? $body['address'] : [];

        // Extract administrative district carefully (avoid confusing neighboring districts).
        $rawDistrict = $addr['state_district']
            ?? $addr['county']
            ?? $addr['city_district']
            ?? $addr['district']
            ?? null;

        $district = $rawDistrict
            ? trim((string) preg_replace('/\s+District$/i', '', (string) $rawDistrict))
            : null;

        $locality = $addr['suburb']
            ?? $addr['neighbourhood']
            ?? $addr['village']
            ?? $addr['town']
            ?? $addr['municipality']
            ?? $addr['city']
            ?? null;

        $state = $addr['state'] ?? null;

        $payload = [
            'latitude' => $lat,
            'longitude' => $lng,
            'district' => $district,
            'locality' => $locality,
            'state' => $state,
            'display_name' => $body['display_name'] ?? null,
            'source' => 'openstreetmap_nominatim',
        ];

        Cache::put($cacheKey, $payload, now()->addMinutes(60));

        return $this->successResponse($payload, 'Location resolved successfully.');
    }

    /**
     * Search places/localities for interactive map pin placement (Nominatim proxy).
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:120'],
        ]);

        $query = trim($validated['q']);
        $cacheKey = 'nominatim_search:' . md5(strtolower($query));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Locations found.');
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Discovery-Platform/2.0 (Educational Local Discovery App)',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'format' => 'jsonv2',
                    'q' => $query,
                    'limit' => 5,
                    'countrycodes' => 'in',
                    'addressdetails' => 1,
                ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Location search is temporarily unavailable. You can place the pin directly on the map.', 503);
        }

        if (! $response->successful()) {
            return $this->errorResponse('Location search is temporarily busy. Please try again shortly.', 503);
        }

        $items = collect($response->json() ?? [])->map(function ($row) {
            $addr = is_array($row['address'] ?? null) ? $row['address'] : [];
            $rawDist = $addr['state_district'] ?? $addr['county'] ?? $addr['city_district'] ?? null;
            return [
                'display_name' => $row['display_name'] ?? '',
                'latitude' => isset($row['lat']) ? (float) $row['lat'] : null,
                'longitude' => isset($row['lon']) ? (float) $row['lon'] : null,
                'district' => $rawDist ? trim((string) preg_replace('/\s+District$/i', '', (string) $rawDist)) : null,
                'locality' => $addr['suburb'] ?? $addr['village'] ?? $addr['town'] ?? $addr['city'] ?? null,
                'postal_code' => $addr['postcode'] ?? null,
            ];
        })->filter(fn ($r) => $r['latitude'] !== null && $r['longitude'] !== null)->values()->all();

        Cache::put($cacheKey, $items, now()->addMinutes(30));

        return $this->successResponse($items, 'Locations found.');
    }

    /**
     * Calculate exact road-route segment distances, total road distance, duration,
     * and polyline geometry using OSRM (no fabricated road distances).
     */
    public function tripRoute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'waypoints' => ['required', 'array', 'min:2', 'max:20'],
            'waypoints.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'waypoints.*.lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $waypoints = $validated['waypoints'];
        $coordString = collect($waypoints)
            ->map(fn ($wp) => sprintf('%.6f,%.6f', (float) $wp['lng'], (float) $wp['lat']))
            ->implode(';');

        $cacheKey = 'osrm_route:' . md5($coordString);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Driving route calculated.');
        }

        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Discovery-Platform/2.0 (Educational Local Discovery App)',
                ])
                ->get("https://router.project-osrm.org/route/v1/driving/{$coordString}", [
                    'overview' => 'full',
                    'geometries' => 'geojson',
                    'steps' => 'false',
                ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Road routing service is temporarily unavailable.', 503);
        }

        if (! $response->successful() || $response->json('code') !== 'Ok') {
            return $this->errorResponse('Could not calculate a road route for these points.', 503);
        }

        $route = $response->json('routes.0');
        $legs = collect($route['legs'] ?? [])->map(fn ($leg, $idx) => [
            'index' => $idx,
            'distance_km' => round(((float) ($leg['distance'] ?? 0)) / 1000, 2),
            'duration_minutes' => round(((float) ($leg['duration'] ?? 0)) / 60, 1),
        ])->values()->all();

        $geometry = collect($route['geometry']['coordinates'] ?? [])
            ->map(fn ($pair) => [(float) $pair[1], (float) $pair[0]])
            ->values()
            ->all();

        $payload = [
            'source' => 'osrm',
            'distance_type' => 'road',
            'total_distance_km' => round(((float) ($route['distance'] ?? 0)) / 1000, 2),
            'total_duration_minutes' => round(((float) ($route['duration'] ?? 0)) / 60, 1),
            'segments' => $legs,
            'geometry' => $geometry,
        ];

        Cache::put($cacheKey, $payload, now()->addMinutes(30));

        return $this->successResponse($payload, 'Driving route calculated.');
    }
}
