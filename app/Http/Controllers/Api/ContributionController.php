<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Place\StorePlaceRequest;
use App\Http\Requests\Place\UpdatePlaceRequest;
use App\Http\Resources\EventResource;
use App\Http\Resources\PlaceResource;
use App\Models\Event;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContributionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = $request->query('type', 'places');

        $counts = [
            'places_total' => Place::where('contributor_id', $user->id)->count(),
            'places_pending' => Place::where('contributor_id', $user->id)->where('verification_status', Place::STATUS_PENDING)->count(),
            'places_approved' => Place::where('contributor_id', $user->id)->where('verification_status', Place::STATUS_APPROVED)->count(),
            'places_rejected' => Place::where('contributor_id', $user->id)->where('verification_status', Place::STATUS_REJECTED)->count(),
            'places_reverification' => Place::where('contributor_id', $user->id)->where('verification_status', Place::STATUS_REVERIFICATION)->count(),
            'places_outdated' => Place::where('contributor_id', $user->id)->where('verification_status', Place::STATUS_OUTDATED)->count(),
            'events_total' => Event::where('contributor_id', $user->id)->count(),
            'events_pending' => Event::where('contributor_id', $user->id)->where('verification_status', Event::STATUS_PENDING)->count(),
        ];

        $perPage = min(50, max(1, (int) $request->query('per_page', 12)));

        if ($type === 'events') {
            $query = Event::with(['category', 'place'])
                ->where('contributor_id', $user->id)
                ->latest();

            if ($status = $request->query('status')) {
                $query->where('verification_status', $status);
            }

            $events = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Event contributions retrieved successfully.',
                'data' => EventResource::collection($events->getCollection()),
                'summary' => $counts,
                'meta' => [
                    'current_page' => $events->currentPage(),
                    'last_page' => $events->lastPage(),
                    'per_page' => $events->perPage(),
                    'total' => $events->total(),
                ],
            ]);
        }

        $query = Place::with(['category', 'images'])
            ->where('contributor_id', $user->id)
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('verification_status', $status);
        }

        $places = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Place contributions retrieved successfully.',
            'data' => PlaceResource::collection($places->getCollection()),
            'summary' => $counts,
            'meta' => [
                'current_page' => $places->currentPage(),
                'last_page' => $places->lastPage(),
                'per_page' => $places->perPage(),
                'total' => $places->total(),
            ],
        ]);
    }

    public function store(StorePlaceRequest $request): JsonResponse
    {
        return app(PlaceController::class)->store($request);
    }

    public function show(Request $request, Place $place): JsonResponse
    {
        if ($place->contributor_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return $this->errorResponse('You do not have permission to view this submission.', 403);
        }

        $place->load(['category', 'images', 'evidence.submitter', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission retrieved successfully.'
        );
    }

    public function update(UpdatePlaceRequest $request, Place $place): JsonResponse
    {
        return app(PlaceController::class)->update($request, $place);
    }

    /**
     * Allow a contributor to respond to an Administrator correction request.
     */
    public function respondToCorrection(Request $request, Place $place): JsonResponse
    {
        if ($place->contributor_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return $this->errorResponse('You do not have permission to respond to this submission.', 403);
        }

        $validated = $request->validate([
            'response' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $place->update([
            'contributor_response' => $validated['response'],
            'verification_status' => Place::STATUS_PENDING,
        ]);

        $place->load(['category', 'images', 'evidence.submitter', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Your response has been sent for administrator review.'
        );
    }
}
