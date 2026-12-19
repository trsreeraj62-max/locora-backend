<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\PlaceResource;
use App\Http\Resources\ReviewResource;
use App\Http\Resources\VerificationRecordResource;
use App\Models\Event;
use App\Models\Place;
use App\Models\Review;
use App\Models\VerificationRecord;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ModeratorController extends Controller
{
    public function __construct(private NotificationService $notificationService)
    {
    }

    public function submissions(Request $request): JsonResponse
    {
        $type = $request->query('type', 'places');
        $status = $request->query('status', Place::STATUS_PENDING);
        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));

        if ($type === 'events') {
            $query = Event::with(['category', 'place', 'contributor', 'evidence.submitter'])->latest();
            if ($status !== 'all') {
                $query->where('verification_status', $status);
            }
            $events = $query->paginate($perPage);

            return $this->paginatedResponse(
                $events,
                EventResource::collection($events->getCollection()),
                'Event submissions retrieved successfully.'
            );
        }

        $query = Place::with(['category', 'images', 'contributor', 'evidence.submitter'])->latest();
        if ($status !== 'all') {
            $query->where('verification_status', $status);
        }
        $places = $query->paginate($perPage);

        return $this->paginatedResponse(
            $places,
            PlaceResource::collection($places->getCollection()),
            'Submissions retrieved successfully.'
        );
    }

    public function showSubmission(Place $place): JsonResponse
    {
        $place->load([
            'category',
            'images',
            'contributor',
            'verifier',
            'evidence.submitter',
            'verificationRecords.moderator',
        ]);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission details retrieved successfully.'
        );
    }

    public function history(Place $place): JsonResponse
    {
        $records = $place->verificationRecords()->with('moderator')->get();

        return $this->successResponse(
            VerificationRecordResource::collection($records),
            'Verification history retrieved successfully.'
        );
    }

    public function approve(Request $request, Place $place): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $place->verification_status;

        $place->update([
            'verification_status' => Place::STATUS_APPROVED,
            'rejection_reason' => null,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'moderator_id' => $request->user()->id,
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_APPROVED,
            'notes' => $validated['notes'] ?? 'Approved by moderator.',
        ]);

        $place->refreshStats();

        $this->notificationService->send(
            $place->contributor_id,
            'place_approved',
            'Submission Approved',
            "Your submission \"{$place->name}\" has been verified and is now live on LOCORA.",
            ['place_id' => $place->id]
        );

        $place->load(['category', 'images', 'verifier', 'verificationRecords.moderator']);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission approved successfully.'
        );
    }

    public function reject(Request $request, Place $place): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $place->verification_status;

        $place->update([
            'verification_status' => Place::STATUS_REJECTED,
            'rejection_reason' => $validated['reason'],
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'moderator_id' => $request->user()->id,
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_REJECTED,
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $place->refreshStats();

        $this->notificationService->send(
            $place->contributor_id,
            'place_rejected',
            'Submission Rejected',
            "Your submission \"{$place->name}\" was rejected. Reason: {$validated['reason']}",
            ['place_id' => $place->id, 'reason' => $validated['reason']]
        );

        $place->load(['category', 'images', 'verifier', 'verificationRecords.moderator']);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission rejected successfully.'
        );
    }

    public function reverify(Request $request, Place $place): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $place->verification_status;

        $place->update([
            'verification_status' => Place::STATUS_REVERIFICATION,
            'rejection_reason' => $validated['reason'],
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'moderator_id' => $request->user()->id,
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_REVERIFICATION,
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $place->refreshStats();

        $this->notificationService->send(
            $place->contributor_id,
            'place_reverification',
            'Re-verification Requested',
            "\"{$place->name}\" has been flagged for re-verification. Reason: {$validated['reason']}",
            ['place_id' => $place->id, 'reason' => $validated['reason']]
        );

        $place->load(['category', 'images', 'verificationRecords.moderator']);

        return $this->successResponse(
            new PlaceResource($place),
            'Place marked for re-verification.'
        );
    }

    public function moderateReview(Request $request, Review $review): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['published', 'hidden', 'flagged'])],
            'moderation_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $review->update([
            'status' => $validated['status'],
            'moderated_by' => $request->user()->id,
            'moderation_notes' => $validated['moderation_notes'] ?? null,
        ]);

        $review->place->refreshStats();
        $review->load('user');

        return $this->successResponse(
            new ReviewResource($review),
            "Review status updated to {$validated['status']}."
        );
    }

    public function approveEvent(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_recommended' => ['nullable', 'boolean'],
        ]);

        $previousStatus = $event->verification_status;

        $event->update([
            'verification_status' => Event::STATUS_APPROVED,
            'rejection_reason' => null,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'is_recommended' => $validated['is_recommended'] ?? $event->is_recommended,
        ]);

        VerificationRecord::create([
            'verifiable_type' => Event::class,
            'verifiable_id' => $event->id,
            'moderator_id' => $request->user()->id,
            'previous_status' => $previousStatus,
            'new_status' => Event::STATUS_APPROVED,
            'notes' => $validated['notes'] ?? 'Event approved by moderator.',
        ]);

        $this->notificationService->send(
            $event->contributor_id,
            'event_approved',
            'Event Approved',
            "Your event \"{$event->title}\" has been verified and published.",
            ['event_id' => $event->id]
        );

        $event->load(['category', 'place', 'contributor']);

        return $this->successResponse(
            new EventResource($event),
            'Event approved successfully.'
        );
    }

    public function rejectEvent(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $event->verification_status;

        $event->update([
            'verification_status' => Event::STATUS_REJECTED,
            'rejection_reason' => $validated['reason'],
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Event::class,
            'verifiable_id' => $event->id,
            'moderator_id' => $request->user()->id,
            'previous_status' => $previousStatus,
            'new_status' => Event::STATUS_REJECTED,
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->notificationService->send(
            $event->contributor_id,
            'event_rejected',
            'Event Rejected',
            "Your event \"{$event->title}\" was rejected. Reason: {$validated['reason']}",
            ['event_id' => $event->id, 'reason' => $validated['reason']]
        );

        $event->load(['category', 'place', 'contributor']);

        return $this->successResponse(
            new EventResource($event),
            'Event rejected successfully.'
        );
    }
}
