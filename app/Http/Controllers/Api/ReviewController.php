<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Place;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request, Place $place): JsonResponse
    {
        $user = $request->user('sanctum');

        $query = $place->reviews()->with('user')->latest();

        if (! $user?->isModerator()) {
            $query->where('status', 'published');
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 10)));
        $reviews = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Reviews retrieved successfully.',
            'data' => ReviewResource::collection($reviews->getCollection()),
            'summary' => [
                'avg_rating' => (float) $place->avg_rating,
                'reviews_count' => (int) $place->reviews_count,
            ],
            'meta' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'per_page' => $reviews->perPage(),
                'total' => $reviews->total(),
            ],
        ]);
    }

    public function store(Request $request, Place $place): JsonResponse
    {
        if ($place->verification_status !== Place::STATUS_APPROVED) {
            return $this->errorResponse('You can only review verified places.', 422);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:150'],
            'comment' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $exists = Review::where('place_id', $place->id)
            ->where('user_id', $request->user()->id)
            ->exists();

        if ($exists) {
            return $this->errorResponse(
                'You have already reviewed this place. Please edit your existing review instead.',
                409
            );
        }

        $review = Review::create([
            'place_id' => $place->id,
            'user_id' => $request->user()->id,
            'rating' => $validated['rating'],
            'title' => $validated['title'] ?? null,
            'comment' => $validated['comment'],
            'status' => 'published',
        ]);

        $place->refreshStats();
        $review->load('user');

        return $this->successResponse(
            new ReviewResource($review),
            'Review submitted successfully.',
            201
        );
    }

    public function update(Request $request, Review $review): JsonResponse
    {
        $this->authorize('update', $review);

        $validated = $request->validate([
            'rating' => ['sometimes', 'required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:150'],
            'comment' => ['sometimes', 'required', 'string', 'min:5', 'max:2000'],
        ]);

        $review->update($validated);
        $review->place->refreshStats();
        $review->load('user');

        return $this->successResponse(
            new ReviewResource($review),
            'Review updated successfully.'
        );
    }

    public function destroy(Review $review): JsonResponse
    {
        $this->authorize('delete', $review);

        $place = $review->place;
        $review->delete();
        $place->refreshStats();

        return $this->successResponse(null, 'Review deleted successfully.');
    }
}
