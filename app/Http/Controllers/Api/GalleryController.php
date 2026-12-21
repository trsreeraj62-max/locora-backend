<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlaceImageResource;
use App\Models\Event;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Models\VerificationRecord;
use App\Services\ImageUploadService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GalleryController extends Controller
{
    public const CONTRIBUTION_TYPES = [
        PlaceImage::TYPE_PLACE,
        PlaceImage::TYPE_BUSINESS,
        PlaceImage::TYPE_EVENT,
        PlaceImage::TYPE_GENERAL,
    ];

    public function __construct(
        private ImageUploadService $imageService,
        private NotificationService $notificationService
    ) {
    }

    /**
     * Public gallery: only APPROVED photographs are returned (place, business, event, or general).
     */
    public function index(Request $request): JsonResponse
    {
        $query = PlaceImage::with(['place', 'event', 'uploader'])
            ->where('status', PlaceImage::STATUS_APPROVED)
            ->where(function ($outer) {
                $outer->whereHas('place', fn ($q) => $q->whereIn('verification_status', [
                    Place::STATUS_APPROVED,
                    Place::STATUS_REVERIFICATION,
                    Place::STATUS_OUTDATED,
                ]))->orWhereHas('event', fn ($q) => $q->where('verification_status', Event::STATUS_APPROVED));
            })
            ->latest();

        if ($placeId = $request->query('place_id')) {
            $query->where('place_id', $placeId);
        }

        if ($eventId = $request->query('event_id')) {
            $query->where('event_id', $eventId);
        }

        if ($type = $request->query('contribution_type')) {
            if (in_array($type, self::CONTRIBUTION_TYPES, true)) {
                $query->where('contribution_type', $type);
            }
        }

        if ($district = $request->query('district')) {
            $query->where(function ($q) use ($district) {
                $q->whereHas('place', fn ($pq) => $pq->where('district', $district))
                    ->orWhereHas('event', fn ($eq) => $eq->where('district', $district));
            });
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('caption', 'like', "%{$search}%")
                    ->orWhereHas('place', fn ($pq) => $pq->where('name', 'like', "%{$search}%")
                        ->orWhere('district', 'like', "%{$search}%"))
                    ->orWhereHas('event', fn ($eq) => $eq->where('title', 'like', "%{$search}%")
                        ->orWhere('district', 'like', "%{$search}%"));
            });
        }

        $perPage = min(48, max(1, (int) $request->query('per_page', 18)));
        $photos = $query->paginate($perPage);

        return $this->paginatedResponse(
            $photos,
            PlaceImageResource::collection($photos->getCollection()),
            'Approved community photographs retrieved successfully.'
        );
    }

    /**
     * Local Contributor / Administrator upload to the Community Photo Gallery.
     * Supports destination, business, event, or general destination photographs.
     * Newly submitted contributor photographs start as Pending.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'place_id' => ['nullable', 'integer', 'exists:places,id'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'contribution_type' => ['nullable', 'string', Rule::in(self::CONTRIBUTION_TYPES)],
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:500'],
        ]);

        if (empty($validated['place_id']) && empty($validated['event_id'])) {
            return $this->errorResponse(
                'Please select an associated destination, business, or event.',
                422
            );
        }

        $contributionType = $validated['contribution_type']
            ?? (! empty($validated['event_id']) && empty($validated['place_id'])
                ? PlaceImage::TYPE_EVENT
                : PlaceImage::TYPE_PLACE);

        $placeId = $validated['place_id'] ?? null;
        $eventId = $validated['event_id'] ?? null;

        $sortOrder = 0;
        if ($placeId) {
            $place = Place::findOrFail($placeId);
            $sortOrder = (int) ($place->images()->max('sort_order') ?? -1) + 1;
        }

        $path = $this->imageService->store($request->file('photo'), 'gallery');
        $isAdmin = $request->user()->isAdmin();

        $photo = PlaceImage::create([
            'place_id' => $placeId,
            'event_id' => $eventId,
            'uploaded_by' => $request->user()->id,
            'path' => $path,
            'caption' => $validated['caption'] ?? null,
            'is_primary' => false,
            'sort_order' => $sortOrder,
            'status' => $isAdmin ? PlaceImage::STATUS_APPROVED : PlaceImage::STATUS_PENDING,
            'source' => PlaceImage::SOURCE_COMMUNITY_GALLERY,
            'contribution_type' => $contributionType,
            'reviewed_by' => $isAdmin ? $request->user()->id : null,
            'reviewed_at' => $isAdmin ? now() : null,
        ]);

        if ($isAdmin) {
            VerificationRecord::create([
                'verifiable_type' => PlaceImage::class,
                'verifiable_id' => $photo->id,
                'admin_id' => $request->user()->id,
                'action' => 'published_directly',
                'previous_status' => null,
                'new_status' => PlaceImage::STATUS_APPROVED,
                'notes' => 'Gallery photograph published directly by administrator.',
            ]);
        }

        $photo->load(['place', 'event', 'uploader']);

        return $this->successResponse(
            new PlaceImageResource($photo),
            $isAdmin
                ? 'Photograph uploaded and published to the community gallery.'
                : 'Photograph submitted successfully and is pending Administrator approval.',
            201
        );
    }

    /**
     * Contributor view of their own submitted gallery photographs & approval statuses.
     */
    public function myPhotos(Request $request): JsonResponse
    {
        $query = PlaceImage::with(['place', 'event', 'uploader'])
            ->where('uploaded_by', $request->user()->id)
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 24)));
        $photos = $query->paginate($perPage);

        return $this->paginatedResponse(
            $photos,
            PlaceImageResource::collection($photos->getCollection()),
            'Your submitted photographs retrieved successfully.'
        );
    }

    /**
     * Delete own photograph (or any photograph if Administrator).
     */
    public function destroy(Request $request, PlaceImage $image): JsonResponse
    {
        $user = $request->user();
        if ($image->uploaded_by !== $user->id && ! $user->isAdmin()) {
            return $this->errorResponse('You do not have permission to delete this photograph.', 403);
        }

        $wasPrimary = $image->is_primary;
        $placeId = $image->place_id;

        $this->imageService->delete($image->path);
        $image->delete();

        if ($wasPrimary && $placeId) {
            $next = PlaceImage::where('place_id', $placeId)
                ->where('status', PlaceImage::STATUS_APPROVED)
                ->orderBy('sort_order')
                ->first();
            $next?->update(['is_primary' => true]);
        }

        return $this->successResponse(null, 'Photograph removed successfully.');
    }

    /**
     * Administrator listing of all gallery photographs (pending/approved/rejected).
     */
    public function adminIndex(Request $request): JsonResponse
    {
        $query = PlaceImage::with(['place', 'event', 'uploader'])->latest();

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($source = $request->query('source')) {
            $query->where('source', $source);
        }

        if ($type = $request->query('contribution_type')) {
            if (in_array($type, self::CONTRIBUTION_TYPES, true)) {
                $query->where('contribution_type', $type);
            }
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 24)));
        $photos = $query->paginate($perPage);

        return $this->paginatedResponse(
            $photos,
            PlaceImageResource::collection($photos->getCollection()),
            'Gallery photographs retrieved for administration.'
        );
    }

    public function approve(Request $request, PlaceImage $image): JsonResponse
    {
        $prevStatus = $image->status;
        $image->update([
            'status' => PlaceImage::STATUS_APPROVED,
            'rejection_reason' => null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => PlaceImage::class,
            'verifiable_id' => $image->id,
            'admin_id' => $request->user()->id,
            'action' => 'approved',
            'previous_status' => $prevStatus,
            'new_status' => PlaceImage::STATUS_APPROVED,
            'notes' => 'Gallery photograph approved by administrator.',
        ]);

        if ($image->uploaded_by) {
            $this->notificationService->send(
                $image->uploaded_by,
                'photo_approved',
                'Photograph Approved',
                'Your community gallery photograph has been approved by an Administrator.',
                ['image_id' => $image->id, 'place_id' => $image->place_id, 'event_id' => $image->event_id]
            );
        }

        $image->load(['place', 'event', 'uploader']);

        return $this->successResponse(
            new PlaceImageResource($image),
            'Photograph approved and published to the community gallery.'
        );
    }

    public function reject(Request $request, PlaceImage $image): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $prevStatus = $image->status;
        $image->update([
            'status' => PlaceImage::STATUS_REJECTED,
            'rejection_reason' => $validated['reason'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        VerificationRecord::create([
            'verifiable_type' => PlaceImage::class,
            'verifiable_id' => $image->id,
            'admin_id' => $request->user()->id,
            'action' => 'rejected',
            'previous_status' => $prevStatus,
            'new_status' => PlaceImage::STATUS_REJECTED,
            'reason' => $validated['reason'],
        ]);

        if ($image->uploaded_by) {
            $this->notificationService->send(
                $image->uploaded_by,
                'photo_rejected',
                'Photograph Rejected',
                "Your community photograph was rejected. Reason: {$validated['reason']}",
                ['image_id' => $image->id, 'place_id' => $image->place_id, 'event_id' => $image->event_id, 'reason' => $validated['reason']]
            );
        }

        $image->load(['place', 'event', 'uploader']);

        return $this->successResponse(
            new PlaceImageResource($image),
            'Photograph rejected successfully.'
        );
    }

    public function updateAssociation(Request $request, PlaceImage $image): JsonResponse
    {
        $validated = $request->validate([
            'place_id' => ['nullable', 'integer', 'exists:places,id'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'contribution_type' => ['sometimes', 'string', Rule::in(self::CONTRIBUTION_TYPES)],
            'caption' => ['nullable', 'string', 'max:500'],
        ]);

        $image->update($validated);
        $image->load(['place', 'event', 'uploader']);

        return $this->successResponse(
            new PlaceImageResource($image),
            'Photograph association updated successfully.'
        );
    }
}
