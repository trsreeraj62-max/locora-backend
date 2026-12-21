<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Place;
use App\Services\GeoSearchService;
use App\Services\OpeningHoursService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/**
 * Kerala-wide Essential Services discovery across all 14 districts.
 *
 * Real-data multi-source strategy (NEVER fabricates entries):
 * 1) Matching LOCORA database records (community/verified & previously imported real OSM listings).
 * 2) OpenStreetMap Overpass API with multi-mirror failover.
 * 3) OpenStreetMap Nominatim real POI search fallback when Overpass mirrors are overloaded/502.
 *
 * Every item explicitly declares its source & whether it is a community-verified LOCORA listing.
 */
class EssentialServiceController extends Controller
{
    private const CATEGORY_CONFIG = [
        'hospital' => [
            'label' => 'Hospitals',
            'osm_query' => ['["amenity"="hospital"]'],
            'nominatim_q' => 'hospital',
            'db_slugs' => ['hospitals'],
        ],
        'clinic' => [
            'label' => 'Clinics',
            'osm_query' => ['["amenity"="clinic"]'],
            'nominatim_q' => 'clinic',
            'db_slugs' => ['clinics'],
        ],
        'pharmacy' => [
            'label' => 'Pharmacies',
            'osm_query' => ['["amenity"="pharmacy"]'],
            'nominatim_q' => 'pharmacy',
            'db_slugs' => ['pharmacies'],
        ],
        'lab' => [
            'label' => 'Medical Laboratories',
            'osm_query' => ['["healthcare"="laboratory"]'],
            'nominatim_q' => 'diagnostic laboratory',
            'db_slugs' => ['medical-labs'],
        ],
        'fuel' => [
            'label' => 'Petrol & Fuel Stations',
            'osm_query' => ['["amenity"="fuel"]'],
            'nominatim_q' => 'petrol pump',
            'db_slugs' => ['petrol-pumps'],
        ],
        'ev_charging' => [
            'label' => 'EV Charging Stations',
            'osm_query' => ['["amenity"="charging_station"]'],
            'nominatim_q' => 'ev charging station',
            'db_slugs' => ['ev-charging'],
        ],
        'parking' => [
            'label' => 'Parking Areas',
            'osm_query' => ['["amenity"="parking"]'],
            'nominatim_q' => 'parking',
            'db_slugs' => ['parking-facilities'],
        ],
        'bus_station' => [
            'label' => 'Bus Stations',
            'osm_query' => ['["amenity"="bus_station"]'],
            'nominatim_q' => 'bus station',
            'db_slugs' => ['bus-stations'],
        ],
        'railway_station' => [
            'label' => 'Railway Stations',
            'osm_query' => ['["railway"="station"]'],
            'nominatim_q' => 'railway station',
            'db_slugs' => ['railway-stations'],
        ],
        'police' => [
            'label' => 'Police Stations',
            'osm_query' => ['["amenity"="police"]'],
            'nominatim_q' => 'police station',
            'db_slugs' => ['police-stations'],
        ],
        'fire_station' => [
            'label' => 'Fire & Rescue Stations',
            'osm_query' => ['["amenity"="fire_station"]'],
            'nominatim_q' => 'fire station',
            'db_slugs' => ['fire-rescue'],
        ],
        'atm' => [
            'label' => 'ATMs',
            'osm_query' => ['["amenity"="atm"]'],
            'nominatim_q' => 'atm',
            'db_slugs' => ['atms'],
        ],
        'bank' => [
            'label' => 'Banks',
            'osm_query' => ['["amenity"="bank"]'],
            'nominatim_q' => 'bank',
            'db_slugs' => ['banks'],
        ],
        'restaurant' => [
            'label' => 'Restaurants',
            'osm_query' => ['["amenity"="restaurant"]'],
            'nominatim_q' => 'restaurant',
            'db_slugs' => ['restaurants', 'food-shops'],
        ],
        'cafe' => [
            'label' => 'Cafes',
            'osm_query' => ['["amenity"="cafe"]'],
            'nominatim_q' => 'cafe',
            'db_slugs' => ['cafes'],
        ],
        'bakery' => [
            'label' => 'Bakeries',
            'osm_query' => ['["shop"="bakery"]'],
            'nominatim_q' => 'bakery',
            'db_slugs' => ['bakeries'],
        ],
        'hotel' => [
            'label' => 'Hotels',
            'osm_query' => ['["tourism"="hotel"]'],
            'nominatim_q' => 'hotel',
            'db_slugs' => ['hotels'],
        ],
        'resort' => [
            'label' => 'Resorts',
            'osm_query' => ['["leisure"="resort"]'],
            'nominatim_q' => 'resort',
            'db_slugs' => ['resorts'],
        ],
        'homestay' => [
            'label' => 'Homestays & Hostels',
            'osm_query' => ['["tourism"="guest_house"]', '["tourism"="hostel"]'],
            'nominatim_q' => 'homestay',
            'db_slugs' => ['hostels-homestays', 'lodges'],
        ],
        'gaming' => [
            'label' => 'Gaming Centres',
            'osm_query' => ['["leisure"="amusement_arcade"]'],
            'nominatim_q' => 'gaming',
            'db_slugs' => ['gaming-zones'],
        ],
        'entertainment' => [
            'label' => 'Entertainment & Parks',
            'osm_query' => ['["leisure"="park"]', '["amenity"="cinema"]'],
            'nominatim_q' => 'park cinema',
            'db_slugs' => ['parks', 'sports-facilities'],
        ],
        'supermarket' => [
            'label' => 'Supermarkets',
            'osm_query' => ['["shop"="supermarket"]'],
            'nominatim_q' => 'supermarket',
            'db_slugs' => ['supermarkets'],
        ],
        'shopping' => [
            'label' => 'Shopping & Markets',
            'osm_query' => ['["shop"="mall"]', '["amenity"="marketplace"]'],
            'nominatim_q' => 'shopping mall',
            'db_slugs' => ['shopping-markets'],
        ],
    ];

    private const OVERPASS_MIRRORS = [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
        'https://lz4.overpass-api.de/api/interpreter',
    ];

    public function __construct(
        private GeoSearchService $geoService,
        private OpeningHoursService $hoursService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'district' => ['nullable', 'string', 'max:80'],
            'locality' => ['nullable', 'string', 'max:120'],
            'category' => ['required', 'string', Rule::in(array_keys(self::CATEGORY_CONFIG))],
            'radius' => ['nullable', 'integer', 'min:500', 'max:500000'],
            'scope' => ['nullable', 'string', Rule::in(['radius', 'district', 'kerala'])],
            'open_now' => ['nullable', 'boolean'],
            'wheelchair' => ['nullable', 'boolean'],
            'partially_accessible' => ['nullable', 'boolean'],
            'ramp' => ['nullable', 'boolean'],
            'lift' => ['nullable', 'boolean'],
            'accessible_toilet' => ['nullable', 'boolean'],
            'accessible_parking' => ['nullable', 'boolean'],
            'free_parking' => ['nullable', 'boolean'],
        ]);

        $category = $validated['category'];
        $cfg = self::CATEGORY_CONFIG[$category];
        $scope = $validated['scope'] ?? 'radius';
        $district = ! empty($validated['district']) ? LocationController::normalizeDistrict($validated['district']) : null;
        if ($district && in_array(strtolower($district), ['kerala', 'all', 'all kerala'], true)) {
            $district = null;
        }
        if ($scope === 'kerala') {
            $district = null;
        }
        $locality = ! empty($validated['locality']) && $scope !== 'kerala' ? trim($validated['locality']) : null;
        $radiusMeters = (int) ($validated['radius'] ?? 10000);
        $filterOpenNow = $request->boolean('open_now');
        $filterWheelchair = $request->boolean('wheelchair');
        $filterPartial = $request->boolean('partially_accessible');
        $filterRamp = $request->boolean('ramp');
        $filterLift = $request->boolean('lift');
        $filterToilet = $request->boolean('accessible_toilet');
        $filterAccParking = $request->boolean('accessible_parking');
        $filterFreeParking = $request->boolean('free_parking');

        $hasCoords = isset($validated['lat'], $validated['lng']);
        $lat = $hasCoords ? (float) $validated['lat'] : null;
        $lng = $hasCoords ? (float) $validated['lng'] : null;

        // If no GPS coords provided, use the selected district's center for proximity sorting/OSM queries
        if (! $hasCoords && $district && isset(LocationController::DISTRICT_CENTERS[$district])) {
            [$lat, $lng] = LocationController::DISTRICT_CENTERS[$district];
        }

        // Only apply radial distance filter when scope === 'radius'
        $effectiveRadiusMeters = $scope === 'radius' ? $radiusMeters : null;

        // 1. Pull real LOCORA DB records matching this category + district/locality/radius
        $dbServices = $this->fetchFromDatabase(
            $category,
            $cfg,
            $district,
            $locality,
            $lat,
            $lng,
            $hasCoords ? $effectiveRadiusMeters : ($district && $scope === 'radius' ? $effectiveRadiusMeters : null),
            $scope
        );

        // 2. Pull external live OpenStreetMap listings (cached 15 min) when scoped to a radius or district center
        $externalServices = [];
        $externalProvider = null;
        $externalWarning = null;
        $osmRadius = $scope === 'district' ? 35000 : min(50000, $radiusMeters);

        if ($scope === 'kerala') {
            $externalProvider = 'database_only';
        } elseif ($lat !== null && $lng !== null) {
            $cacheKey = sprintf('kerala_svc:%s:%s:%s:%s:%0.3f:%0.3f:%d', $scope, $category, $district ?? 'all', $locality ?? 'all', $lat, $lng, $osmRadius);
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $externalServices = $cached['services'] ?? [];
                $externalProvider = $cached['provider'] ?? null;
            } else {
                $overpass = $this->fetchFromOverpass($category, $cfg, $lat, $lng, $osmRadius);
                if ($overpass !== null) {
                    $externalServices = $overpass;
                    $externalProvider = 'openstreetmap_overpass';
                } else {
                    $nominatim = $this->fetchFromNominatim($category, $cfg, $lat, $lng, $osmRadius, $district, $locality);
                    if ($nominatim !== null) {
                        $externalServices = $nominatim;
                        $externalProvider = 'openstreetmap_nominatim';
                    } else {
                        $externalWarning = 'Live OpenStreetMap search is temporarily busy. Showing available saved listings.';
                    }
                }
                if ($externalProvider !== null) {
                    Cache::put($cacheKey, [
                        'services' => $externalServices,
                        'provider' => $externalProvider,
                    ], now()->addMinutes(15));
                }
            }
        } elseif (! $district) {
            $externalProvider = 'database_only';
        }

        // Merge and deduplicate (prefer verified LOCORA listings over duplicate external entries)
        $merged = $this->deduplicateAndSort($dbServices, $externalServices, $lat, $lng);

        // Enforce strict facility & accessibility filters when requested (missing info is NEVER treated as true).
        $anyFilter = $filterOpenNow || $filterWheelchair || $filterPartial || $filterRamp || $filterLift || $filterToilet || $filterAccParking || $filterFreeParking;
        if ($anyFilter) {
            $merged = array_values(array_filter($merged, function (array $item) use ($filterOpenNow, $filterWheelchair, $filterPartial, $filterRamp, $filterLift, $filterToilet, $filterAccParking, $filterFreeParking) {
                $ad = $item['accessibility_details'] ?? [];
                if ($filterOpenNow && (($item['open_status']['is_open'] ?? null) !== true)) {
                    return false;
                }
                if ($filterWheelchair && (($item['wheelchair_accessible'] ?? null) !== true) && (($ad['level'] ?? '') !== 'yes')) {
                    return false;
                }
                if ($filterPartial && (($ad['level'] ?? '') !== 'partial')) {
                    return false;
                }
                if ($filterRamp && (($ad['ramp'] ?? '') !== 'yes')) {
                    return false;
                }
                if ($filterLift && (($ad['lift'] ?? '') !== 'yes')) {
                    return false;
                }
                if ($filterToilet && (($ad['accessible_toilet'] ?? '') !== 'yes')) {
                    return false;
                }
                if ($filterAccParking && (($ad['accessible_parking'] ?? '') !== 'yes')) {
                    return false;
                }
                if ($filterFreeParking && (($item['free_parking'] ?? null) !== true)) {
                    return false;
                }
                return true;
            }));
        }

        $payload = [
            'category' => $category,
            'category_label' => $cfg['label'],
            'district' => $district,
            'locality' => $locality,
            'scope' => $scope,
            'origin' => $lat !== null && $lng !== null ? ['lat' => $lat, 'lng' => $lng] : null,
            'radius_meters' => $scope === 'radius' ? $radiusMeters : null,
            'filters_applied' => [
                'open_now' => $filterOpenNow,
                'wheelchair' => $filterWheelchair,
                'free_parking' => $filterFreeParking,
            ],
            'source' => $externalProvider ?? ($dbServices ? 'locora_database' : 'none'),
            'external_warning' => $externalWarning,
            'attribution' => 'Community-verified LOCORA listings are clearly marked. External results are © OpenStreetMap contributors and not community-verified.',
            'count' => count($merged),
            'db_count' => count($dbServices),
            'external_count' => count($externalServices),
            'services' => $merged,
        ];

        return $this->successResponse($payload, 'Essential services retrieved successfully.');
    }

    private function fetchFromDatabase(
        string $category,
        array $cfg,
        ?string $district,
        ?string $locality,
        ?float $lat,
        ?float $lng,
        ?int $radiusMeters,
        string $scope = 'radius'
    ): array {
        $catIds = Category::whereIn('slug', $cfg['db_slugs'])->pluck('id');
        if ($catIds->isEmpty()) {
            return [];
        }

        $query = Place::with('category')
            ->whereIn('verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ])
            ->whereIn('category_id', $catIds);

        if ($district) {
            $query->where('district', $district);
        }

        if ($locality) {
            $locNorm = str_ireplace('payyannur', 'payyanur', $locality);
            $query->where(function ($q) use ($locality, $locNorm) {
                $q->where('locality', 'like', "%{$locality}%")
                    ->orWhere('locality', 'like', "%{$locNorm}%")
                    ->orWhere('area', 'like', "%{$locNorm}%")
                    ->orWhere('address', 'like', "%{$locNorm}%");
            });
        }

        if ($lat !== null && $lng !== null && $radiusMeters !== null && $scope === 'radius') {
            $this->geoService->applyNearbyFilter($query, $lat, $lng, $radiusMeters / 1000);
        }

        $places = $query->limit(250)->get();
        $out = [];
        foreach ($places as $p) {
            $isExternal = $p->data_source === 'external_osm' || ! empty($p->external_source);
            $distance = ($lat !== null && $lng !== null && $p->latitude && $p->longitude)
                ? $this->geoService->distanceKm($lat, $lng, (float) $p->latitude, (float) $p->longitude)
                : null;

            $openStatus = $this->hoursService->computeStatus($p->hours_status, $p->weekly_hours);
            $facilities = is_array($p->facilities) ? $p->facilities : [];
            $wheelchair = $this->evaluateWheelchair($facilities, $p->accessibility);
            $freeParking = $this->evaluateFreeParking($facilities, $p->parking_info);

            $out[] = [
                'id' => 'db-' . $p->id,
                'place_id' => $p->id,
                'osm_id' => $p->external_id,
                'name' => $p->name,
                'category' => $category,
                'category_label' => $cfg['label'],
                'district' => $p->district,
                'locality' => $p->locality,
                'latitude' => (float) $p->latitude,
                'longitude' => (float) $p->longitude,
                'distance_km' => $distance,
                'address' => $p->address,
                'opening_hours' => $p->opening_hours,
                'hours_status' => $p->hours_status ?? 'unknown',
                'open_status' => $openStatus,
                'accessibility' => $p->accessibility,
                'accessibility_details' => [
                    'level' => $p->accessibility_level ?? 'not_sure',
                    'ramp' => $p->wheelchair_ramp ?? 'not_sure',
                    'lift' => $p->wheelchair_lift ?? 'not_sure',
                    'accessible_toilet' => $p->accessible_toilet ?? 'not_sure',
                    'accessible_parking' => $p->accessible_parking ?? 'not_sure',
                    'step_free_entrance' => $p->step_free_entrance ?? 'not_sure',
                    'accessible_seating' => $p->accessible_seating ?? 'not_sure',
                    'notes' => $p->accessibility_notes,
                    'verification_status' => $p->accessibility_verification_status ?? 'unverified',
                    'verification_notes' => $p->accessibility_verification_notes,
                ],
                'wheelchair_accessible' => ($p->accessibility_level === 'yes') ? true : $wheelchair,
                'parking_info' => $p->parking_info,
                'free_parking' => $freeParking,
                'facilities' => $facilities,
                'phone' => $p->contact_phone,
                'website' => $p->website,
                'verification_status' => $p->verification_status,
                'verification_label' => $p->verification_label,
                'source' => $isExternal ? 'openstreetmap' : 'locora_verified',
                'source_label' => $isExternal ? 'External Data (OpenStreetMap)' : 'LOCORA Verified Listing',
                'is_verified_community_listing' => ! $isExternal && $p->verification_status === Place::STATUS_APPROVED,
            ];
        }

        return $out;
    }

    private function evaluateWheelchair(array $facilities, ?string $accessibility): ?bool
    {
        $negPattern = '/\b(no|not|without|non[- ]?|unavailable|none)\b[\w\s]{0,20}\bwheelchair\b|\bwheelchair\b[\w\s]{0,20}\b(not available|unavailable|no|none|inaccessible)\b/i';
        $hasPositive = false;
        $hasNegative = false;

        foreach ($facilities as $item) {
            $txt = trim((string) $item);
            if ($txt === '' || ! preg_match('/\bwheelchair\b/i', $txt)) {
                continue;
            }
            if (preg_match($negPattern, $txt)) {
                $hasNegative = true;
            } else {
                $hasPositive = true;
            }
        }

        $acc = trim((string) ($accessibility ?? ''));
        if ($acc !== '' && preg_match('/\bwheelchair\b/i', $acc)) {
            if (preg_match($negPattern, $acc)) {
                $hasNegative = true;
            } else {
                $hasPositive = true;
            }
        }

        if ($hasPositive && ! $hasNegative) {
            return true;
        }
        if ($hasNegative) {
            return false;
        }

        return null;
    }

    private function evaluateFreeParking(array $facilities, ?string $parkingInfo): ?bool
    {
        $posPattern = '/\bfree\s+(car|bike|two[- ]?wheeler|vehicle|public|private|on[- ]?site)?\s*parking\b|\bparking\s*[:\-–]?\s*free\b/i';
        $negPattern = '/\b(no|not|without)\b[\w\s]{0,16}\bfree\s+parking\b|\bpaid\s+parking\s+only\b/i';

        $hasPositive = false;
        $hasNegative = false;

        foreach ($facilities as $item) {
            $txt = trim((string) $item);
            if ($txt === '') {
                continue;
            }
            if (preg_match($negPattern, $txt)) {
                $hasNegative = true;
            } elseif (preg_match($posPattern, $txt)) {
                $hasPositive = true;
            }
        }

        $info = trim((string) ($parkingInfo ?? ''));
        if ($info !== '') {
            if (preg_match($negPattern, $info)) {
                $hasNegative = true;
            } elseif (preg_match($posPattern, $info)) {
                $hasPositive = true;
            }
        }

        if ($hasPositive && ! $hasNegative) {
            return true;
        }
        if ($hasNegative) {
            return false;
        }

        return null;
    }

    private function fetchFromOverpass(string $category, array $cfg, float $lat, float $lng, int $radiusMeters): ?array
    {
        $unionLines = [];
        foreach ($cfg['osm_query'] as $filter) {
            $unionLines[] = "node{$filter}(around:{$radiusMeters},{$lat},{$lng});";
            $unionLines[] = "way{$filter}(around:{$radiusMeters},{$lat},{$lng});";
        }
        $query = '[out:json][timeout:6];(' . implode('', $unionLines) . ');out center 35;';

        foreach (self::OVERPASS_MIRRORS as $mirror) {
            try {
                $response = Http::timeout(6)
                    ->withHeaders([
                        'User-Agent' => 'LOCORA-Kerala-Discovery/3.0 (Educational Local Discovery App)',
                        'Accept' => 'application/json',
                    ])
                    ->asForm()
                    ->post($mirror, ['data' => $query]);

                if (! $response->successful()) {
                    continue;
                }

                $elements = $response->json('elements');
                if (! is_array($elements)) {
                    continue;
                }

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
                        $name = $cfg['label'] . ' (Unnamed OSM entry)';
                    }
                    $addressParts = array_filter([
                        $tags['addr:housenumber'] ?? null,
                        $tags['addr:street'] ?? null,
                        $tags['addr:suburb'] ?? ($tags['addr:place'] ?? null),
                        $tags['addr:city'] ?? ($tags['addr:district'] ?? null),
                        $tags['addr:postcode'] ?? null,
                    ]);

                    $wheelchairTag = strtolower(trim((string) ($tags['wheelchair'] ?? '')));
                    $wheelchairVal = $wheelchairTag === 'yes' ? true : ($wheelchairTag === 'no' ? false : null);
                    $feeTag = strtolower(trim((string) ($tags['fee'] ?? ($tags['parking:fee'] ?? ''))));
                    $freeParkingVal = ($category === 'parking' && $feeTag === 'no')
                        ? true
                        : (($category === 'parking' && $feeTag === 'yes') ? false : null);
                    $rawHours = trim((string) ($tags['opening_hours'] ?? ''));
                    $osmOpenStatus = $rawHours === '24/7'
                        ? ['is_open' => true, 'status' => 'open', 'label' => 'Open 24/7 (OSM)', 'timezone' => 'Asia/Kolkata']
                        : ['is_open' => null, 'status' => 'unknown', 'label' => 'Hours not verified', 'timezone' => 'Asia/Kolkata'];

                    $results[] = [
                        'id' => ($el['type'] ?? 'node') . '-' . ($el['id'] ?? ''),
                        'osm_id' => $el['id'] ?? null,
                        'osm_type' => $el['type'] ?? 'node',
                        'name' => $name,
                        'category' => $category,
                        'category_label' => $cfg['label'],
                        'latitude' => (float) $elLat,
                        'longitude' => (float) $elLng,
                        'distance_km' => $this->geoService->distanceKm($lat, $lng, (float) $elLat, (float) $elLng),
                        'address' => $addressParts ? implode(', ', $addressParts) : null,
                        'opening_hours' => $rawHours !== '' ? $rawHours : null,
                        'open_status' => $osmOpenStatus,
                        'wheelchair_accessible' => $wheelchairVal,
                        'free_parking' => $freeParkingVal,
                        'phone' => $tags['phone'] ?? ($tags['contact:phone'] ?? null),
                        'website' => $tags['website'] ?? ($tags['contact:website'] ?? null),
                        'brand' => $tags['brand'] ?? null,
                        'source' => 'openstreetmap',
                        'source_label' => 'External Data (OpenStreetMap)',
                        'is_verified_community_listing' => false,
                    ];
                }

                return $results;
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    private function fetchFromNominatim(
        string $category,
        array $cfg,
        float $lat,
        float $lng,
        int $radiusMeters,
        ?string $district,
        ?string $locality
    ): ?array {
        $latDelta = max(0.03, min(0.35, ($radiusMeters / 111000)));
        $lngDelta = max(0.03, min(0.35, ($radiusMeters / (111000 * max(0.2, cos(deg2rad($lat)))))));
        $viewbox = sprintf('%0.4f,%0.4f,%0.4f,%0.4f', $lng - $lngDelta, $lat + $latDelta, $lng + $lngDelta, $lat - $latDelta);

        $placePart = $locality ?: ($district ?: 'Kerala');
        $q = $cfg['nominatim_q'] . ' ' . $placePart . ' Kerala';

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'LOCORA-Kerala-Discovery/3.0 (Educational Local Discovery App)',
                    'Accept' => 'application/json',
                ])
                ->get('https://nominatim.openstreetmap.org/search', [
                    'format' => 'jsonv2',
                    'q' => $q,
                    'limit' => 25,
                    'bounded' => 1,
                    'viewbox' => $viewbox,
                    'countrycodes' => 'in',
                    'addressdetails' => 1,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $rows = $response->json();
            if (! is_array($rows)) {
                return null;
            }

            $results = [];
            foreach ($rows as $row) {
                if (! isset($row['lat'], $row['lon'])) {
                    continue;
                }
                $elLat = (float) $row['lat'];
                $elLng = (float) $row['lon'];
                $distKm = $this->geoService->distanceKm($lat, $lng, $elLat, $elLng);
                if ($distKm > ($radiusMeters / 1000) * 1.35) {
                    continue;
                }

                $addr = is_array($row['address'] ?? null) ? $row['address'] : [];
                $rawDist = $addr['state_district'] ?? $addr['county'] ?? $addr['city_district'] ?? null;
                $resolvedDist = LocationController::normalizeDistrict($rawDist ? (string) $rawDist : null);

                // Avoid returning unrelated district entries when filtering a specific district
                if ($district && $resolvedDist && strcasecmp($resolvedDist, $district) !== 0) {
                    continue;
                }

                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    $name = trim(explode(',', (string) ($row['display_name'] ?? ''))[0] ?? '');
                }
                if ($name === '') {
                    continue;
                }

                $results[] = [
                    'id' => ($row['osm_type'] ?? 'node') . '-' . ($row['osm_id'] ?? uniqid()),
                    'osm_id' => $row['osm_id'] ?? null,
                    'osm_type' => $row['osm_type'] ?? 'node',
                    'name' => $name,
                    'category' => $category,
                    'category_label' => $cfg['label'],
                    'district' => $resolvedDist ?: $district,
                    'locality' => $addr['suburb'] ?? $addr['village'] ?? $addr['town'] ?? $addr['city'] ?? null,
                    'latitude' => $elLat,
                    'longitude' => $elLng,
                    'distance_km' => $distKm,
                    'address' => $row['display_name'] ?? null,
                    'opening_hours' => null,
                    'open_status' => ['is_open' => null, 'status' => 'unknown', 'label' => 'Hours not verified', 'timezone' => 'Asia/Kolkata'],
                    'wheelchair_accessible' => null,
                    'free_parking' => null,
                    'phone' => null,
                    'website' => null,
                    'source' => 'openstreetmap',
                    'source_label' => 'External Data (OpenStreetMap)',
                    'is_verified_community_listing' => false,
                ];
            }

            return $results;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function deduplicateAndSort(array $dbServices, array $externalServices, ?float $lat, ?float $lng): array
    {
        $seenKeys = [];
        $combined = [];

        foreach (array_merge($dbServices, $externalServices) as $item) {
            $normName = strtolower(preg_replace('/[^a-z0-9]/', '', $item['name'] ?? ''));
            $coordKey = sprintf('%0.3f:%0.3f', $item['latitude'] ?? 0, $item['longitude'] ?? 0);
            $key = $normName . '|' . $coordKey;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $combined[] = $item;
        }

        if ($lat !== null && $lng !== null) {
            usort($combined, fn ($a, $b) => ($a['distance_km'] ?? 99999) <=> ($b['distance_km'] ?? 99999));
        } else {
            usort($combined, fn ($a, $b) => strcmp($a['name'] ?? '', $b['name'] ?? ''));
        }

        return $combined;
    }
}
