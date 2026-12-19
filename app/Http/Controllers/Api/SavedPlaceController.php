<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceResource;
use App\Models\Place;
use App\Models\SavedPlace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavedPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', 12)));

        $saved = SavedPlace::with(['place.category', 'place.images'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate($perPage);

        $places = $saved->getCollection()
            ->pluck('place')
            ->filter();

        return $this->paginatedResponse(
            $saved,
            PlaceResource::collection($places),
            'Saved places retrieved successfully.'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'place_id' => ['required', 'integer', 'exists:places,id'],
        ]);

        $place = Place::findOrFail($validated['place_id']);

        if ($place->verification_status !== Place::STATUS_APPROVED) {
            return $this->errorResponse('Only verified places can be saved.', 422);
        }

        $saved = SavedPlace::firstOrCreate([
            'user_id' => $request->user()->id,
            'place_id' => $place->id,
        ]);

        if (! $saved->wasRecentlyCreated) {
            return $this->successResponse([
                'id' => $saved->id,
                'place_id' => $place->id,
            ], 'Place is already saved.');
        }

        $place->refreshStats();

        return $this->successResponse([
            'id' => $saved->id,
            'place_id' => $place->id,
        ], 'Place saved successfully.', 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $saved = SavedPlace::where('user_id', $request->user()->id)
            ->where(function ($q) use ($id) {
                $q->where('place_id', $id)->orWhere('id', $id);
            })
            ->first();

        if (! $saved) {
            return $this->errorResponse('Saved place not found.', 404);
        }

        $place = $saved->place;
        $saved->delete();

        if ($place) {
            $place->refreshStats();
        }

        return $this->successResponse(null, 'Place removed from saved list.');
    }
}
