<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\VisitConfirmationResource;
use App\Models\Place;
use App\Models\VisitConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitConfirmationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));

        $visits = VisitConfirmation::with(['place.category', 'place.images'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('visited_at')
            ->paginate($perPage);

        return $this->paginatedResponse(
            $visits,
            VisitConfirmationResource::collection($visits->getCollection()),
            'Visited places history retrieved successfully.'
        );
    }

    public function store(Request $request, Place $place): JsonResponse
    {
        if ($place->verification_status !== Place::STATUS_APPROVED) {
            return $this->errorResponse('You can only confirm visits to verified places.', 422);
        }

        $validated = $request->validate([
            'visited_at' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $alreadyConfirmed = VisitConfirmation::where('place_id', $place->id)
            ->where('user_id', $request->user()->id)
            ->exists();

        if ($alreadyConfirmed) {
            return $this->errorResponse('You have already confirmed a visit to this place.', 409);
        }

        $visit = VisitConfirmation::create([
            'place_id' => $place->id,
            'user_id' => $request->user()->id,
            'visited_at' => $validated['visited_at'] ?? now(),
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $place->refreshStats();
        $visit->load(['place.category', 'place.images']);

        return $this->successResponse(
            new VisitConfirmationResource($visit),
            'Visit confirmed successfully.',
            201
        );
    }
}
