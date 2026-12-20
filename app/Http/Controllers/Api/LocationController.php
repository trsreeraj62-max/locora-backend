<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Provides Kerala-wide geographic hierarchy (14 districts -> LSGs/towns/localities),
 * Nominatim reverse-geocoding & place search, and OSRM road routing (with optional
 * turn-by-turn steps for Live Navigation).
 */
class LocationController extends Controller
{
    public const DISTRICT_CENTERS = [
        'Kasaragod' => [12.4996, 74.9869],
        'Kannur' => [11.8745, 75.3704],
        'Wayanad' => [11.6103, 76.0824],
        'Kozhikode' => [11.2588, 75.7804],
        'Malappuram' => [11.0510, 76.0711],
        'Palakkad' => [10.7867, 76.6548],
        'Thrissur' => [10.5276, 76.2144],
        'Ernakulam' => [9.9312, 76.2673],
        'Idukki' => [9.8494, 76.9682],
        'Kottayam' => [9.5916, 76.5222],
        'Alappuzha' => [9.4981, 76.3388],
        'Pathanamthitta' => [9.2648, 76.7870],
        'Kollam' => [8.8932, 76.6141],
        'Thiruvananthapuram' => [8.5241, 76.9366],
    ];

    public const DISTRICT_ALIASES = [
        'kasargod' => 'Kasaragod',
        'cannanore' => 'Kannur',
        'calicut' => 'Kozhikode',
        'palghat' => 'Palakkad',
        'trichur' => 'Thrissur',
        'cochin' => 'Ernakulam',
        'kochi' => 'Ernakulam',
        'alleppey' => 'Alappuzha',
        'quilon' => 'Kollam',
        'trivandrum' => 'Thiruvananthapuram',
    ];

    public static function normalizeDistrict(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }
        $clean = trim((string) preg_replace('/\s+District$/i', '', trim($raw)));
        $lower = strtolower($clean);
        if (isset(self::DISTRICT_ALIASES[$lower])) {
            return self::DISTRICT_ALIASES[$lower];
        }
        foreach (Location::KERALA_DISTRICTS as $d) {
            if (strtolower($d) === $lower) {
                return $d;
            }
        }
        return $clean;
    }

    /**
     * GET /api/locations/districts
     * Lists all 14 official Kerala districts with coordinates, locality count,
     * and publicly visible listing count.
     */
    public function districts(): JsonResponse
    {
        $localityCounts = Location::where('is_active', true)
            ->selectRaw('district, COUNT(*) as cnt')
            ->groupBy('district')
            ->pluck('cnt', 'district');

        $placeCounts = Place::whereIn('verification_status', [
            Place::STATUS_APPROVED,
            Place::STATUS_REVERIFICATION,
            Place::STATUS_OUTDATED,
        ])
            ->selectRaw('district, COUNT(*) as cnt')
            ->groupBy('district')
            ->pluck('cnt', 'district');

        $items = [];
        foreach (Location::KERALA_DISTRICTS as $district) {
            [$lat, $lng] = self::DISTRICT_CENTERS[$district];
            $items[] = [
                'name' => $district,
                'state' => 'Kerala',
                'latitude' => $lat,
                'longitude' => $lng,
                'localities_count' => (int) ($localityCounts[$district] ?? 0),
                'places_count' => (int) ($placeCounts[$district] ?? 0),
            ];
        }

        return $this->successResponse([
            'state' => 'Kerala',
            'total_districts' => count($items),
            'total_places' => (int) array_sum(array_column($items, 'places_count')),
            'districts' => $items,
        ], 'Kerala districts retrieved successfully.');
    }

    /**
     * GET /api/locations/localities?district=&q=&type=
     * Returns Kerala towns, corporations, municipalities, grama panchayats, and localities.
     */
    public function localities(Request $request): JsonResponse
    {
        $query = Location::where('is_active', true);

        if ($district = $request->query('district')) {
            $norm = self::normalizeDistrict($district);
            if ($norm && strtolower($norm) !== 'kerala' && strtolower($norm) !== 'all') {
                $query->where('district', $norm);
            }
        }

        if ($type = $request->query('type')) {
            $query->where('local_body_type', $type);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $normSearch = strtolower(str_ireplace('payyannur', 'payyanur', $search));
            $query->where(function ($q) use ($search, $normSearch) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$normSearch}%")
                    ->orWhere('district', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$normSearch}%")
                    ->orWhere('aliases', 'like', "%{$search}%")
                    ->orWhere('aliases', 'like', "%{$normSearch}%");
            });
        }

        $items = $query
            ->withCount(['places' => fn ($q) => $q->whereIn('verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ])])
            ->orderBy('district')
            ->orderBy('name')
            ->limit(250)
            ->get()
            ->map(fn (Location $loc) => [
                'id' => $loc->id,
                'state' => $loc->state,
                'district' => $loc->district,
                'name' => $loc->name,
                'slug' => $loc->slug,
                'aliases' => $loc->aliases ?? [],
                'local_body_type' => $loc->local_body_type,
                'local_body_label' => $loc->local_body_label,
                'latitude' => $loc->latitude,
                'longitude' => $loc->longitude,
                'places_count' => (int) ($loc->places_count ?? 0),
                'source' => $loc->source,
            ]);

        return $this->successResponse($items, 'Localities retrieved successfully.');
    }

    public function reverseGeocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];

        $cacheKey = sprintf('nominatim_rev:%0.3f:%0.3f', $lat, $lng);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Location resolved successfully.');
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Discovery-Platform/3.0 (Educational Local Discovery App)',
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

        $rawDistrict = $addr['state_district']
            ?? $addr['county']
            ?? $addr['city_district']
            ?? $addr['district']
            ?? null;

        $district = self::normalizeDistrict($rawDistrict ? (string) $rawDistrict : null);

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
     * Search places/localities across Kerala/India for map pin placement or trip origin selection.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
            'district' => ['nullable', 'string', 'max:80'],
        ]);

        $query = trim($validated['q']);
        $district = $validated['district'] ? self::normalizeDistrict($validated['district']) : null;
        $fullQuery = $district && ! str_contains(strtolower($query), strtolower($district))
            ? "{$query}, {$district}, Kerala"
            : $query;

        $cacheKey = 'nominatim_search:' . md5(strtolower($fullQuery));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Locations found.');
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Discovery-Platform/3.0 (Educational Local Discovery App)',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'format' => 'jsonv2',
                    'q' => $fullQuery,
                    'limit' => 6,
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
                'district' => self::normalizeDistrict($rawDist ? (string) $rawDist : null),
                'locality' => $addr['suburb'] ?? $addr['village'] ?? $addr['town'] ?? $addr['city'] ?? null,
                'postal_code' => $addr['postcode'] ?? null,
                'state' => $addr['state'] ?? null,
            ];
        })->filter(fn ($r) => $r['latitude'] !== null && $r['longitude'] !== null)->values()->all();

        Cache::put($cacheKey, $items, now()->addMinutes(30));

        return $this->successResponse($items, 'Locations found.');
    }

    /**
     * Calculate exact road-route segment distances, total road distance, duration,
     * polyline geometry, and optional turn-by-turn steps via OSRM for Live Navigation.
     */
    public function tripRoute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'waypoints' => ['required', 'array', 'min:2', 'max:20'],
            'waypoints.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'waypoints.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'steps' => ['nullable', 'boolean'],
        ]);

        $includeSteps = (bool) ($validated['steps'] ?? false);
        $waypoints = $validated['waypoints'];
        $coordString = collect($waypoints)
            ->map(fn ($wp) => sprintf('%.6f,%.6f', (float) $wp['lng'], (float) $wp['lat']))
            ->implode(';');

        $cacheKey = 'osrm_route:' . ($includeSteps ? 'steps:' : 'basic:') . md5($coordString);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Driving route calculated.');
        }

        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Discovery-Platform/3.0 (Educational Local Discovery App)',
                ])
                ->get("https://router.project-osrm.org/route/v1/driving/{$coordString}", [
                    'overview' => 'full',
                    'geometries' => 'geojson',
                    'steps' => $includeSteps ? 'true' : 'false',
                ]);
        } catch (\Throwable $e) {
            return $this->errorResponse('Road routing service is temporarily unavailable.', 503);
        }

        if (! $response->successful() || $response->json('code') !== 'Ok') {
            return $this->errorResponse('Could not calculate a road route for these points.', 503);
        }

        $route = $response->json('routes.0');
        $legs = collect($route['legs'] ?? [])->map(function ($leg, $idx) use ($includeSteps) {
            $entry = [
                'index' => $idx,
                'distance_km' => round(((float) ($leg['distance'] ?? 0)) / 1000, 2),
                'duration_minutes' => round(((float) ($leg['duration'] ?? 0)) / 60, 1),
            ];

            if ($includeSteps) {
                $entry['steps'] = collect($leg['steps'] ?? [])->map(function ($step) {
                    $maneuver = $step['maneuver'] ?? [];
                    $type = (string) ($maneuver['type'] ?? 'continue');
                    $modifier = (string) ($maneuver['modifier'] ?? '');
                    $road = trim((string) ($step['name'] ?? ''));
                    $loc = $maneuver['location'] ?? null;

                    return [
                        'instruction' => $this->formatManeuverInstruction($type, $modifier, $road),
                        'road_name' => $road ?: null,
                        'maneuver_type' => $type,
                        'modifier' => $modifier ?: null,
                        'distance_m' => round((float) ($step['distance'] ?? 0)),
                        'duration_s' => round((float) ($step['duration'] ?? 0)),
                        'latitude' => is_array($loc) && count($loc) >= 2 ? (float) $loc[1] : null,
                        'longitude' => is_array($loc) && count($loc) >= 2 ? (float) $loc[0] : null,
                    ];
                })->values()->all();
            }

            return $entry;
        })->values()->all();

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

    private function formatManeuverInstruction(string $type, string $modifier, string $road): string
    {
        $roadSuffix = $road !== '' ? " onto {$road}" : '';
        $modLabel = $modifier !== '' ? str_replace('_', ' ', $modifier) : '';

        return match ($type) {
            'depart' => 'Start' . ($modLabel ? " heading {$modLabel}" : '') . ($road !== '' ? " on {$road}" : ''),
            'arrive' => 'Arrive at destination',
            'turn' => 'Turn ' . ($modLabel ?: 'ahead') . $roadSuffix,
            'new name' => 'Continue' . $roadSuffix,
            'merge' => 'Merge ' . ($modLabel ?: '') . $roadSuffix,
            'on ramp', 'off ramp' => 'Take the ramp ' . ($modLabel ?: '') . $roadSuffix,
            'fork' => 'Keep ' . ($modLabel ?: 'ahead') . ' at the fork' . $roadSuffix,
            'roundabout', 'rotary' => 'Enter the roundabout' . $roadSuffix,
            'exit roundabout', 'exit rotary' => 'Exit the roundabout' . $roadSuffix,
            'end of road' => 'Turn ' . ($modLabel ?: 'ahead') . ' at the end of the road' . $roadSuffix,
            default => 'Continue ' . ($modLabel ?: 'straight') . $roadSuffix,
        };
    }
}
