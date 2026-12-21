<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Event\StoreEventRequest;
use App\Http\Requests\Event\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\VerificationRecord;
use App\Services\ImageUploadService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EventController extends Controller
{
    public function __construct(private ImageUploadService $imageService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $query = Event::with(['category', 'place', 'contributor']);

        if ($user?->isAdmin() && $request->has('verification_status')) {
            $query->where('verification_status', $request->query('verification_status'));
        } elseif (! $user?->isAdmin() || $request->boolean('verified_only', true)) {
            $query->where('verification_status', Event::STATUS_APPROVED);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('location_name', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%");
            });
        }

        if ($district = $request->query('district')) {
            $query->where('district', $district);
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($request->boolean('recommended')) {
            $query->where('is_recommended', true);
        }

        $today = Carbon::today()->toDateString();
        $timeline = $request->query('status');

        if ($timeline === 'upcoming') {
            $query->whereDate('start_date', '>', $today)->orderBy('start_date');
        } elseif ($timeline === 'ongoing') {
            $query->whereDate('start_date', '<=', $today)
                ->whereRaw('COALESCE(end_date, start_date) >= ?', [$today])
                ->orderBy('start_date');
        } elseif ($timeline === 'past') {
            $query->whereRaw('COALESCE(end_date, start_date) < ?', [$today])
                ->orderByDesc('start_date');
        } else {
            $query->orderBy('start_date');
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 12)));
        $events = $query->paginate($perPage);

        return $this->paginatedResponse(
            $events,
            EventResource::collection($events->getCollection()),
            'Events retrieved successfully.'
        );
    }

    public function show(Request $request, Event $event): JsonResponse
    {
        $user = $request->user('sanctum');

        if ($event->verification_status !== Event::STATUS_APPROVED) {
            if (! $user || ($event->contributor_id !== $user->id && ! $user->isAdmin())) {
                return $this->errorResponse('This event is not publicly available.', 404);
            }
        }

        $relations = ['category', 'place', 'contributor'];
        if ($user && ($event->contributor_id === $user->id || $user->isAdmin())) {
            $relations[] = 'verificationRecords.admin';
        }

        $event->load($relations);

        return $this->successResponse(
            new EventResource($event),
            'Event details retrieved successfully.'
        );
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $this->authorize('create', Event::class);

        $data = $request->validated();
        $normDistrict = LocationController::normalizeDistrict($data['district'] ?? null) ?? $data['district'];
        $data['district'] = $normDistrict;

        // Prevent duplicate event submissions (same title, district, and start_date)
        $duplicateExists = Event::withTrashed()
            ->whereRaw('LOWER(title) = ?', [strtolower(trim($data['title']))])
            ->where('district', $normDistrict)
            ->whereDate('start_date', $data['start_date'])
            ->whereNull('deleted_at')
            ->exists();

        if ($duplicateExists) {
            return $this->errorResponse(
                'An event with this same title, district, and date has already been submitted.',
                409
            );
        }

        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $this->imageService->store($request->file('image'), 'events');
        }
        unset($data['image']);

        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $event = Event::create([
            ...$data,
            'contributor_id' => $user->id,
            'slug' => $this->generateUniqueSlug($data['title']),
            'image_path' => $imagePath,
            'verification_status' => $isAdmin ? Event::STATUS_APPROVED : Event::STATUS_PENDING,
            'accessibility_verification_status' => 'unverified',
            'verified_by' => $isAdmin ? $user->id : null,
            'verified_at' => $isAdmin ? now() : null,
        ]);

        if ($isAdmin) {
            VerificationRecord::create([
                'verifiable_type' => Event::class,
                'verifiable_id' => $event->id,
                'admin_id' => $user->id,
                'action' => 'published_directly',
                'previous_status' => null,
                'new_status' => Event::STATUS_APPROVED,
                'notes' => 'Event published directly by administrator.',
            ]);
        }

        $event->load(['category', 'place', 'contributor']);

        return $this->successResponse(
            new EventResource($event),
            $isAdmin
                ? 'Event published directly and is now live on LOCORA.'
                : 'Event submitted successfully and is pending Administrator verification.',
            201
        );
    }

    public function update(UpdateEventRequest $request, Event $event): JsonResponse
    {
        $this->authorize('update', $event);

        $data = $request->validated();

        if (! $request->user()->isAdmin()) {
            unset($data['is_recommended']);
        }

        if ($request->hasFile('image')) {
            $oldPath = $event->image_path;
            $data['image_path'] = $this->imageService->store($request->file('image'), 'events');
            if ($oldPath) {
                $this->imageService->delete($oldPath);
            }
        }
        unset($data['image']);

        if (isset($data['title']) && $data['title'] !== $event->title) {
            $data['slug'] = $this->generateUniqueSlug($data['title'], $event->id);
        }

        if (! $request->user()->isAdmin() && $event->verification_status === Event::STATUS_APPROVED) {
            $data['verification_status'] = Event::STATUS_REVERIFICATION;
        }

        $event->update($data);
        $event->load(['category', 'place', 'contributor']);

        return $this->successResponse(
            new EventResource($event),
            'Event updated successfully.'
        );
    }

    public function destroy(Event $event): JsonResponse
    {
        $this->authorize('delete', $event);

        $event->delete();

        return $this->successResponse(null, 'Event deleted successfully.');
    }

    private function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'event';
        $slug = $base;
        $counter = 1;

        while (
            Event::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
