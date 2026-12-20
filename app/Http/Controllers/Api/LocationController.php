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
}
