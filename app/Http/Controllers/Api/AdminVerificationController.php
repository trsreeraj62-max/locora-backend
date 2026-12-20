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

/**
 * Handles all verification, moderation, correction-request, re-verification,
 * and freshness-audit responsibilities — exclusively for Administrators.
 */
class AdminVerificationController extends Controller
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

        $query = Place::with([
            'category',
            'images.uploader',
            'contributor',
            'verifier',
            'evidence.submitter',
            'verificationRecords.admin',
        ])->latest();

        if ($type === 'businesses') {
            $query->where('listing_type', Place::TYPE_BUSINESS);
        } elseif ($type === 'destinations') {
            $query->where('listing_type', Place::TYPE_PLACE);
        }

        if ($status !== 'all') {
            $query->where('verification_status', $status);
        }

        if ($district = $request->query('district')) {
            $normDistrict = LocationController::normalizeDistrict($district);
            if ($normDistrict && ! in_array(strtolower($normDistrict), ['kerala', 'all'], true)) {
                $query->where('district', $normDistrict);
            }
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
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
            'images.uploader',
            'contributor',
            'verifier',
            'evidence.submitter',
            'verificationRecords.admin',
        ]);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission details retrieved successfully.'
        );
    }

    public function history(Place $place): JsonResponse
    {
        $records = $place->verificationRecords()->with('admin')->get();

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
            'correction_notes' => null,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'last_checked_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'admin_id' => $request->user()->id,
            'action' => 'approved',
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_APPROVED,
            'notes' => $validated['notes'] ?? 'Approved by administrator.',
        ]);

        $place->refreshStats();

        $this->notificationService->send(
            $place->contributor_id,
            'place_approved',
            'Submission Approved',
            "Your submission \"{$place->name}\" has been verified by an administrator and is now live on LOCORA.",
            ['place_id' => $place->id]
        );

        $place->load(['category', 'images.uploader', 'verifier', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission approved and verified successfully.'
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
            'last_checked_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'admin_id' => $request->user()->id,
            'action' => 'rejected',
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
            "Your submission \"{$place->name}\" was rejected by an administrator. Reason: {$validated['reason']}",
            ['place_id' => $place->id, 'reason' => $validated['reason']]
        );

        $place->load(['category', 'images.uploader', 'verifier', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Submission rejected successfully.'
        );
    }

    public function requestCorrection(Request $request, Place $place): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $place->verification_status;

        $place->update([
            'verification_status' => Place::STATUS_PENDING,
            'correction_notes' => $validated['reason'],
            'last_checked_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'admin_id' => $request->user()->id,
            'action' => 'correction_requested',
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_PENDING,
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? 'Administrator requested corrections from contributor.',
        ]);

        $this->notificationService->send(
            $place->contributor_id,
            'place_correction_requested',
            'Corrections Requested',
            "An administrator requested corrections for \"{$place->name}\": {$validated['reason']}",
            ['place_id' => $place->id, 'reason' => $validated['reason']]
        );

        $place->load(['category', 'images.uploader', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Correction request sent to contributor.'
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
            'last_checked_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'admin_id' => $request->user()->id,
            'action' => 'reverification_requested',
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_REVERIFICATION,
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $place->refreshStats();

        $this->notificationService->send(
            $place->contributor_id,
            'place_reverification',
            'Re-check Requested',
            "\"{$place->name}\" has been flagged as Needs Re-check. Reason: {$validated['reason']}",
            ['place_id' => $place->id, 'reason' => $validated['reason']]
        );

        $place->load(['category', 'images.uploader', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Place marked as Needs Re-check.'
        );
    }

    public function markOutdated(Request $request, Place $place): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousStatus = $place->verification_status;

        $place->update([
            'verification_status' => Place::STATUS_OUTDATED,
            'rejection_reason' => $validated['reason'],
            'last_checked_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'admin_id' => $request->user()->id,
            'action' => 'marked_outdated',
            'previous_status' => $previousStatus,
            'new_status' => Place::STATUS_OUTDATED,
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->notificationService->send(
            $place->contributor_id,
            'place_outdated',
            'Destination Marked Outdated',
            "\"{$place->name}\" has been marked as Outdated. Reason: {$validated['reason']}",
            ['place_id' => $place->id, 'reason' => $validated['reason']]
        );

        $place->load(['category', 'images.uploader', 'verificationRecords.admin']);

        return $this->successResponse(
            new PlaceResource($place),
            'Place marked as Outdated.'
        );
    }

    /**
     * Enforce the 6-month (Needs Re-check) and 12-month (Outdated) verification rules.
     */
    public function refreshFreshness(Request $request): JsonResponse
    {
        $now = now();
        $sixMonthsAgo = $now->copy()->subMonths(6);
        $twelveMonthsAgo = $now->copy()->subMonths(12);

        $markedOutdated = 0;
        $markedRecheck = 0;

        $outdatedPlaces = Place::whereIn('verification_status', [Place::STATUS_APPROVED, Place::STATUS_REVERIFICATION])
            ->whereNotNull('verified_at')
            ->where('verified_at', '<=', $twelveMonthsAgo)
            ->get();

        foreach ($outdatedPlaces as $place) {
            $prev = $place->verification_status;
            $place->update(['verification_status' => Place::STATUS_OUTDATED]);
            VerificationRecord::create([
                'verifiable_type' => Place::class,
                'verifiable_id' => $place->id,
                'admin_id' => $request->user()->id,
                'action' => 'auto_outdated_12m',
                'previous_status' => $prev,
                'new_status' => Place::STATUS_OUTDATED,
                'reason' => 'Destination has not been re-verified within 12 months.',
            ]);
            $markedOutdated++;
        }

        $recheckPlaces = Place::where('verification_status', Place::STATUS_APPROVED)
            ->whereNotNull('verified_at')
            ->where('verified_at', '<=', $sixMonthsAgo)
            ->where('verified_at', '>', $twelveMonthsAgo)
            ->get();

        foreach ($recheckPlaces as $place) {
            $prev = $place->verification_status;
            $place->update(['verification_status' => Place::STATUS_REVERIFICATION]);
            VerificationRecord::create([
                'verifiable_type' => Place::class,
                'verifiable_id' => $place->id,
                'admin_id' => $request->user()->id,
                'action' => 'auto_recheck_6m',
                'previous_status' => $prev,
                'new_status' => Place::STATUS_REVERIFICATION,
                'reason' => 'Destination exceeded 6 months since last verification and needs re-check.',
            ]);
            $markedRecheck++;
        }

        return $this->successResponse([
            'marked_needs_recheck' => $markedRecheck,
            'marked_outdated' => $markedOutdated,
        ], 'Verification freshness rules applied successfully.');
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
            'correction_notes' => null,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
            'is_recommended' => $validated['is_recommended'] ?? $event->is_recommended,
        ]);

        VerificationRecord::create([
            'verifiable_type' => Event::class,
            'verifiable_id' => $event->id,
            'admin_id' => $request->user()->id,
            'action' => 'approved',
            'previous_status' => $previousStatus,
            'new_status' => Event::STATUS_APPROVED,
            'notes' => $validated['notes'] ?? 'Event approved by administrator.',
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
            'admin_id' => $request->user()->id,
            'action' => 'rejected',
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
