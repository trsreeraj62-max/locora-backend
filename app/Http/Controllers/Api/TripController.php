<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TripPlaceResource;
use App\Http\Resources\TripResource;
use App\Models\Place;
use App\Models\Trip;
use App\Models\TripPlace;
use App\Services\GeoSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TripController extends Controller
{
    public function __construct(private GeoSearchService $geoService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $trips = Trip::withCount('tripPlaces')
            ->with(['tripPlaces.place.category', 'tripPlaces.place.images'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return $this->successResponse(
            TripResource::collection($trips),
            'Trips retrieved successfully.'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        $trip = Trip::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'is_public' => $validated['is_public'] ?? false,
        ]);

        $trip->loadCount('tripPlaces');

        return $this->successResponse(
            new TripResource($trip),
            'Trip created successfully.',
            201
        );
    }

    public function show(Trip $trip): JsonResponse
    {
        $this->authorize('view', $trip);

        $trip->loadCount('tripPlaces')
            ->load(['tripPlaces.place.category', 'tripPlaces.place.images']);

        return $this->successResponse(
            new TripResource($trip),
            'Trip itinerary retrieved successfully.'
        );
    }

    public function update(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('update', $trip);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $trip->update($validated);
        $trip->loadCount('tripPlaces')
            ->load(['tripPlaces.place.category', 'tripPlaces.place.images']);

        return $this->successResponse(
            new TripResource($trip),
            'Trip updated successfully.'
        );
    }

    public function destroy(Trip $trip): JsonResponse
    {
        $this->authorize('delete', $trip);

        $trip->delete();

        return $this->successResponse(null, 'Trip deleted successfully.');
    }

    public function addPlace(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('update', $trip);

        $validated = $request->validate([
            'place_id' => ['required', 'integer', 'exists:places,id'],
            'day_number' => ['nullable', 'integer', 'min:1', 'max:365'],
            'visit_order' => ['nullable', 'integer', 'min:1', 'max:500'],
            'planned_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $place = Place::findOrFail($validated['place_id']);

        if ($place->verification_status !== Place::STATUS_APPROVED) {
            return $this->errorResponse('Only verified places can be added to a trip.', 422);
        }

        if ($trip->tripPlaces()->where('place_id', $place->id)->exists()) {
            return $this->errorResponse('This place is already in your trip.', 409);
        }

        $day = $validated['day_number'] ?? 1;
        $nextOrder = $validated['visit_order'] ?? ((int) $trip->tripPlaces()->where('day_number', $day)->max('visit_order') + 1);

        $tripPlace = TripPlace::create([
            'trip_id' => $trip->id,
            'place_id' => $place->id,
            'day_number' => $day,
            'visit_order' => $nextOrder,
            'planned_time' => $validated['planned_time'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $tripPlace->load(['place.category', 'place.images']);

        return $this->successResponse(
            new TripPlaceResource($tripPlace),
            'Destination added to trip successfully.',
            201
        );
    }

    public function removePlace(Trip $trip, int $placeId): JsonResponse
    {
        $this->authorize('update', $trip);

        $tripPlace = $trip->tripPlaces()
            ->where(function ($q) use ($placeId) {
                $q->where('place_id', $placeId)->orWhere('id', $placeId);
            })
            ->first();

        if (! $tripPlace) {
            return $this->errorResponse('Destination not found in this trip.', 404);
        }

        $tripPlace->delete();

        return $this->successResponse(null, 'Destination removed from trip.');
    }

    public function reorderPlaces(Request $request, Trip $trip): JsonResponse
    {
        $this->authorize('update', $trip);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.place_id' => ['required', 'integer', 'exists:places,id'],
            'items.*.day_number' => ['required', 'integer', 'min:1', 'max:365'],
            'items.*.visit_order' => ['required', 'integer', 'min:1', 'max:500'],
            'items.*.planned_time' => ['nullable', 'date_format:H:i,H:i:s'],
        ]);

        DB::transaction(function () use ($trip, $validated) {
            foreach ($validated['items'] as $item) {
                $trip->tripPlaces()
                    ->where('place_id', $item['place_id'])
                    ->update([
                        'day_number' => $item['day_number'],
                        'visit_order' => $item['visit_order'],
                        'planned_time' => $item['planned_time'] ?? null,
                    ]);
            }
        });

        $trip->loadCount('tripPlaces')
            ->load(['tripPlaces.place.category', 'tripPlaces.place.images']);

        return $this->successResponse(
            new TripResource($trip),
            'Trip destination order updated successfully.'
        );
    }

    /**
     * Structured itinerary export payload designed for PDF generation on the React frontend.
     */
    public function export(Trip $trip): JsonResponse
    {
        $this->authorize('view', $trip);

        $trip->load(['user', 'tripPlaces.place.category']);

        $days = [];
        $totalDistanceKm = 0.0;
        $grouped = $trip->tripPlaces->groupBy('day_number');

        foreach ($grouped as $dayNumber => $stops) {
            $stopsList = [];
            $prevLat = null;
            $prevLng = null;

            foreach ($stops->values() as $stop) {
                $place = $stop->place;
                $legDistance = null;

                if ($prevLat !== null && $prevLng !== null && $place) {
                    $legDistance = $this->geoService->distanceKm(
                        $prevLat,
                        $prevLng,
                        (float) $place->latitude,
                        (float) $place->longitude
                    );
                    $totalDistanceKm += $legDistance;
                }

                if ($place) {
                    $prevLat = (float) $place->latitude;
                    $prevLng = (float) $place->longitude;
                }

                $stopsList[] = [
                    'visit_order' => (int) $stop->visit_order,
                    'planned_time' => $stop->planned_time,
                    'notes' => $stop->notes,
                    'distance_from_previous_km' => $legDistance,
                    'place' => $place ? [
                        'id' => $place->id,
                        'name' => $place->name,
                        'district' => $place->district,
                        'address' => $place->address,
                        'category' => $place->category?->name,
                        'latitude' => (float) $place->latitude,
                        'longitude' => (float) $place->longitude,
                        'entry_fee' => (float) ($place->entry_fee ?? 0),
                        'opening_hours' => $place->opening_hours,
                    ] : null,
                ];
            }

            $days[] = [
                'day_number' => (int) $dayNumber,
                'stops' => $stopsList,
            ];
        }

        return $this->successResponse([
            'trip' => [
                'id' => $trip->id,
                'title' => $trip->title,
                'description' => $trip->description,
                'start_date' => $trip->start_date?->format('Y-m-d'),
                'end_date' => $trip->end_date?->format('Y-m-d'),
                'owner' => $trip->user?->name,
                'total_stops' => $trip->tripPlaces->count(),
                'estimated_distance_km' => round($totalDistanceKm, 2),
                'generated_at' => now()->toISOString(),
            ],
            'days' => $days,
        ], 'Trip itinerary export data generated successfully.');
    }
}
