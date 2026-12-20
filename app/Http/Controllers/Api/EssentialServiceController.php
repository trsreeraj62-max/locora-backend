<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\GeoSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/**
 * Queries real OpenStreetMap Overpass API data for Nearby Essential Services.
 * Never fabricates or caches invented places. External results are explicitly
 * marked as sourced from OpenStreetMap (not community-verified LOCORA listings).
 */
class EssentialServiceController extends Controller
{
    private const CATEGORY_TAGS = [
        'hospital' => [
            'label' => 'Hospitals',
            'osm_query' => ['["amenity"="hospital"]', '["amenity"="clinic"]'],
        ],
        'fuel' => [
            'label' => 'Petrol Stations',
            'osm_query' => ['["amenity"="fuel"]'],
        ],
        'parking' => [
            'label' => 'Parking Areas',
            'osm_query' => ['["amenity"="parking"]'],
        ],
        'restaurant' => [
            'label' => 'Restaurants',
            'osm_query' => ['["amenity"="restaurant"]', '["amenity"="cafe"]'],
        ],
        'pharmacy' => [
            'label' => 'Pharmacies',
            'osm_query' => ['["amenity"="pharmacy"]'],
        ],
    ];

    public function __construct(private GeoSearchService $geoService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'category' => ['required', 'string', Rule::in(array_keys(self::CATEGORY_TAGS))],
            'radius' => ['nullable', 'integer', 'min:500', 'max:25000'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        $category = $validated['category'];
        $radiusMeters = (int) ($validated['radius'] ?? 5000);

        // Round coordinates to 3 decimals (~110m) to improve cache hit rate & respect Overpass rate limits.
        $cacheKey = sprintf('osm_services:%s:%0.3f:%0.3f:%d', $category, $lat, $lng, $radiusMeters);

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->successResponse($cached, 'Nearby essential services retrieved from cache (OpenStreetMap).');
        }

        $tagFilters = self::CATEGORY_TAGS[$category]['osm_query'];
        $unionLines = [];
        foreach ($tagFilters as $filter) {
            $unionLines[] = "node{$filter}(around:{$radiusMeters},{$lat},{$lng});";
            $unionLines[] = "way{$filter}(around:{$radiusMeters},{$lat},{$lng});";
        }
        $query = '[out:json][timeout:12];(' . implode('', $unionLines) . ');out center 35;';

        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Kerala-Discovery/2.0 (Educational Local Discovery App)',
                    'Accept' => 'application/json',
                ])
                ->asForm()
                ->post('https://overpass-api.de/api/interpreter', [
                    'data' => $query,
                ]);
        } catch (\Throwable $e) {
            return $this->errorResponse(
                'Nearby services could not be loaded right now. Please try again in a moment.',
                503
            );
        }

        if (! $response->successful()) {
            return $this->errorResponse(
                'Nearby services are temporarily busy. Please try again in a moment.',
                503
            );
        }

        $elements = $response->json('elements', []);
        $results = [];

        foreach ($elements as $el) {
            $elLat = $el['lat'] ?? ($el['center']['lat'] ?? null);
            $elLng = $el['lon'] ?? ($el['center']['lon'] ?? null);
            if ($elLat === null || $elLng === null) {
                continue;
            }

            $tags = $el['tags'] ?? [];
            $name = $tags['name'] ?? ($tags['operator'] ?? ($tags['brand'] ?? null));
            if (! $name) {
                $name = self::CATEGORY_TAGS[$category]['label'] . ' (Unnamed OSM entry)';
            }

            $addressParts = array_filter([
                $tags['addr:housenumber'] ?? null,
                $tags['addr:street'] ?? null,
                $tags['addr:suburb'] ?? ($tags['addr:place'] ?? null),
                $tags['addr:city'] ?? ($tags['addr:district'] ?? null),
                $tags['addr:postcode'] ?? null,
            ]);

            $results[] = [
                'id' => ($el['type'] ?? 'node') . '-' . ($el['id'] ?? ''),
                'osm_id' => $el['id'] ?? null,
                'osm_type' => $el['type'] ?? 'node',
                'name' => $name,
                'category' => $category,
                'category_label' => self::CATEGORY_TAGS[$category]['label'],
                'latitude' => (float) $elLat,
                'longitude' => (float) $elLng,
                'distance_km' => $this->geoService->distanceKm($lat, $lng, (float) $elLat, (float) $elLng),
                'address' => $addressParts ? implode(', ', $addressParts) : null,
                'opening_hours' => $tags['opening_hours'] ?? null,
                'phone' => $tags['phone'] ?? ($tags['contact:phone'] ?? null),
                'website' => $tags['website'] ?? ($tags['contact:website'] ?? null),
                'brand' => $tags['brand'] ?? null,
                'source' => 'openstreetmap',
                'source_label' => 'External Data (OpenStreetMap)',
                'is_verified_community_listing' => false,
            ];
        }

        usort($results, fn ($a, $b) => $a['distance_km'] <=> $b['distance_km']);

        $payload = [
            'category' => $category,
            'category_label' => self::CATEGORY_TAGS[$category]['label'],
            'origin' => ['lat' => $lat, 'lng' => $lng],
            'radius_meters' => $radiusMeters,
            'source' => 'openstreetmap',
            'attribution' => 'Map data © OpenStreetMap contributors. External results — not community-verified LOCORA listings.',
            'count' => count($results),
            'services' => $results,
        ];

        Cache::put($cacheKey, $payload, now()->addMinutes(15));

        return $this->successResponse($payload, 'Nearby essential services retrieved from OpenStreetMap.');
    }
}
