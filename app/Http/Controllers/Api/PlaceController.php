<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Place\StorePlaceRequest;
use App\Http\Requests\Place\UpdatePlaceRequest;
use App\Http\Resources\EvidenceResource;
use App\Http\Resources\PlaceImageResource;
use App\Http\Resources\PlaceMapMarkerResource;
use App\Http\Resources\PlaceResource;
use App\Models\Evidence;
use App\Models\Location;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Models\VerificationRecord;
use App\Services\GeoSearchService;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PlaceController extends Controller
{
    public function __construct(
        private GeoSearchService $geoService,
        private ImageUploadService $imageService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Place::with(['category', 'images', 'contributor']);
        $user = $request->user('sanctum');

        // Public users only see publicly visible places unless admin requests otherwise.
        if ($user?->isAdmin() && $request->has('status')) {
            if ($request->query('status') !== 'all') {
                $query->where('verification_status', $request->query('status'));
            }
        } elseif (! $user?->isAdmin() || $request->boolean('verified_only', true)) {
            $query->whereIn('verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ]);
        }

        if ($search = $request->query('q')) {
            $normalized = str_ireplace('payyannur', 'payyanur', trim($search));
            $alt = str_ireplace('payyanur', 'payyannur', $normalized);
            $query->where(function ($q) use ($search, $normalized, $alt) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$normalized}%")
                    ->orWhere('name', 'like', "%{$alt}%")
                    ->orWhere('description', 'like', "%{$normalized}%")
                    ->orWhere('short_description', 'like', "%{$normalized}%")
                    ->orWhere('district', 'like', "%{$normalized}%")
                    ->orWhere('locality', 'like', "%{$normalized}%")
                    ->orWhere('locality', 'like', "%{$alt}%")
                    ->orWhere('area', 'like', "%{$normalized}%")
                    ->orWhere('address', 'like', "%{$normalized}%");
            });
        }

        if ($state = $request->query('state')) {
            $query->where('state', $state);
        }

        if ($locationId = $request->query('location_id')) {
            $query->where('location_id', $locationId);
        }

        if ($localBodyType = $request->query('local_body_type')) {
            $query->where('local_body_type', $localBodyType);
        }

        if ($area = $request->query('area')) {
            $areaSlug = strtolower(str_ireplace('payyannur', 'payyanur', trim($area)));
            $query->where(function ($q) use ($areaSlug, $area) {
                $q->where('area', $areaSlug)
                    ->orWhere('locality', 'like', "%{$area}%")
                    ->orWhere('locality', 'like', "%{$areaSlug}%");
            });
        }

        if ($locality = $request->query('locality')) {
            $locNorm = str_ireplace('payyannur', 'payyanur', trim($locality));
            $query->where(function ($q) use ($locality, $locNorm) {
                $q->where('locality', 'like', "%{$locality}%")
                    ->orWhere('locality', 'like', "%{$locNorm}%");
            });
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($categorySlug = $request->query('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        if ($categoriesCsv = $request->query('categories')) {
            $slugs = array_values(array_filter(array_map('trim', explode(',', (string) $categoriesCsv))));
            if ($slugs) {
                $query->whereHas('category', fn ($q) => $q->whereIn('slug', $slugs));
            }
        }

        if ($district = $request->query('district')) {
            $normDistrict = LocationController::normalizeDistrict($district);
            if ($normDistrict && ! in_array(strtolower($normDistrict), ['kerala', 'all'], true)) {
                $query->where('district', $normDistrict);
            }
        }

        if ($listingType = $request->query('listing_type')) {
            $query->where('listing_type', $listingType);
        }

        // Structured accessibility filters (strict DB values only)
        if ($request->boolean('wheelchair_accessible') || $request->query('accessibility_level') === 'yes') {
            $query->where('accessibility_level', 'yes');
        }
        if ($request->boolean('partially_accessible') || $request->query('accessibility_level') === 'partial') {
            $query->where('accessibility_level', 'partial');
        }
        if ($request->boolean('ramp_available')) {
            $query->where('wheelchair_ramp', 'yes');
        }
        if ($request->boolean('lift_available')) {
            $query->where('wheelchair_lift', 'yes');
        }
        if ($request->boolean('accessible_toilet')) {
            $query->where('accessible_toilet', 'yes');
        }
        if ($request->boolean('accessible_parking')) {
            $query->where('accessible_parking', 'yes');
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $radius = $request->query('radius');
        $hasCoords = is_numeric($lat) && is_numeric($lng);

        if ($hasCoords) {
            $this->geoService->applyNearbyFilter(
                $query,
                (float) $lat,
                (float) $lng,
                is_numeric($radius) ? (float) $radius : null
            );
        }

        $sort = $request->query('sort', 'rating');
        $driver = $query->getConnection()->getDriverName();

        match ($sort) {
            'newest' => $query->orderByDesc('created_at'),
            'popular' => $query->orderByDesc('visits_count')->orderByDesc('saves_count'),
            'distance' => $hasCoords && in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)
                ? $query->orderBy('distance_km')
                : $query->orderByDesc('avg_rating')->orderByDesc('reviews_count'),
            default => $query->orderByDesc('avg_rating')->orderByDesc('reviews_count'),
        };

        $perPage = min(500, max(1, (int) $request->query('per_page', 12)));
        $places = $query->paginate($perPage);

        if ($hasCoords) {
            $collection = $this->geoService->attachDistances($places->getCollection(), (float) $lat, (float) $lng);
            if ($sort === 'distance' && $driver === 'sqlite') {
                $collection = $collection->sortBy('distance_km')->values();
            }
            $places->setCollection($collection);
        }

        return $this->paginatedResponse(
            $places,
            PlaceResource::collection($places->getCollection()),
            'Places retrieved successfully.'
        );
    }

    public function mapMarkers(Request $request): JsonResponse
    {
        $query = Place::with(['category', 'approvedImages'])
            ->whereIn('verification_status', [
                Place::STATUS_APPROVED,
                Place::STATUS_REVERIFICATION,
                Place::STATUS_OUTDATED,
            ]);

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%");
            });
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($area = $request->query('area')) {
            $areaSlug = strtolower(str_ireplace('payyannur', 'payyanur', trim($area)));
            $query->where(function ($q) use ($areaSlug, $area) {
                $q->where('area', $areaSlug)
                    ->orWhere('locality', 'like', "%{$area}%")
                    ->orWhere('locality', 'like', "%{$areaSlug}%");
            });
        }

        if ($locality = $request->query('locality')) {
            $locNorm = str_ireplace('payyannur', 'payyanur', trim($locality));
            $query->where(function ($q) use ($locality, $locNorm) {
                $q->where('locality', 'like', "%{$locality}%")
                    ->orWhere('locality', 'like', "%{$locNorm}%");
            });
        }

        if ($district = $request->query('district')) {
            $normDistrict = LocationController::normalizeDistrict($district);
            if ($normDistrict && ! in_array(strtolower($normDistrict), ['kerala', 'all'], true)) {
                $query->where('district', $normDistrict);
            }
        }

        if ($listingType = $request->query('listing_type')) {
            $query->where('listing_type', $listingType);
        }

        // Structured accessibility filters (strict DB values only)
        if ($request->boolean('wheelchair_accessible') || $request->query('accessibility_level') === 'yes') {
            $query->where('accessibility_level', 'yes');
        }
        if ($request->boolean('partially_accessible') || $request->query('accessibility_level') === 'partial') {
            $query->where('accessibility_level', 'partial');
        }
        if ($request->boolean('ramp_available')) {
            $query->where('wheelchair_ramp', 'yes');
        }
        if ($request->boolean('lift_available')) {
            $query->where('wheelchair_lift', 'yes');
        }
        if ($request->boolean('accessible_toilet')) {
            $query->where('accessible_toilet', 'yes');
        }
        if ($request->boolean('accessible_parking')) {
            $query->where('accessible_parking', 'yes');
        }

        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $radius = $request->query('radius');
        $hasCoords = is_numeric($lat) && is_numeric($lng);

        if ($hasCoords) {
            $this->geoService->applyNearbyFilter(
                $query,
                (float) $lat,
                (float) $lng,
                is_numeric($radius) ? (float) $radius : null
            );
        }

        $markers = $query->orderByDesc('avg_rating')->orderByDesc('reviews_count')->limit(500)->get();

        if ($hasCoords) {
            $markers = $this->geoService->attachDistances($markers, (float) $lat, (float) $lng);
        }

        return $this->successResponse(
            PlaceMapMarkerResource::collection($markers),
            'Map markers retrieved successfully.'
        );
    }

    public function show(Request $request, Place $place): JsonResponse
    {
        $user = $request->user('sanctum');

        $isPubliclyVisible = in_array($place->verification_status, [
            Place::STATUS_APPROVED,
            Place::STATUS_REVERIFICATION,
            Place::STATUS_OUTDATED,
        ], true);

        if (! $isPubliclyVisible) {
            if (! $user || ($place->contributor_id !== $user->id && ! $user->isAdmin())) {
                return $this->errorResponse('This place is not publicly available.', 404);
            }
        }

        $relations = ['category', 'approvedImages.uploader', 'contributor', 'verifier'];
        if ($user && ($place->contributor_id === $user->id || $user->isAdmin())) {
            $relations[] = 'images.uploader';
            $relations[] = 'evidence.submitter';
            $relations[] = 'verificationRecords.admin';
        }

        $place->load($relations);

        return $this->successResponse(
            new PlaceResource($place),
            'Place details retrieved successfully.'
        );
    }

    public function store(StorePlaceRequest $request): JsonResponse
    {
        $this->authorize('create', Place::class);

        $data = $request->validated();
        $images = array_slice($data['images'] ?? [], 0, Place::MAX_SUBMISSION_PHOTOS);
        unset($data['images']);

        $slug = $this->generateUniqueSlug($data['name']);

        $feeType = $data['entry_fee_type'] ?? 'unknown';
        if ($feeType === 'free') {
            $data['entry_fee'] = 0;
        } elseif ($feeType === 'unknown') {
            $data['entry_fee'] = null;
        }
        $data['entry_fee_type'] = $feeType;

        if (($data['hours_status'] ?? 'unknown') !== 'known') {
            $data['hours_status'] = 'unknown';
            $data['weekly_hours'] = null;
        }

        if (empty($data['description']) && ! empty($data['short_description'])) {
            $data['description'] = $data['short_description'];
        }

        $normDistrict = LocationController::normalizeDistrict($data['district'] ?? null) ?? ($data['district'] ?? null);
        if ($normDistrict) {
            $data['district'] = $normDistrict;
        }
        $locationId = null;
        if ($normDistrict && ! empty($data['locality'])) {
            $loc = Location::firstOrCreate(
                [
                    'state' => 'Kerala',
                    'district' => $normDistrict,
                    'slug' => Str::slug($data['locality']),
                ],
                [
                    'name' => trim($data['locality']),
                    'local_body_type' => $data['local_body_type'] ?? 'locality',
                    'source' => 'contributor_submitted',
                    'is_active' => true,
                ]
            );
            $locationId = $loc->id;
            $data['local_body_type'] = $data['local_body_type'] ?? $loc->local_body_type;
        }

        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $place = Place::create([
            ...$data,
            'state' => 'Kerala',
            'location_id' => $locationId,
            'contributor_id' => $user->id,
            'listing_type' => $data['listing_type'] ?? Place::TYPE_PLACE,
            'slug' => $slug,
            'verification_status' => $isAdmin ? Place::STATUS_APPROVED : Place::STATUS_PENDING,
            'accessibility_verification_status' => 'unverified',
            'data_source' => $isAdmin ? 'admin_verified' : 'contributor_submitted',
            'verified_by' => $isAdmin ? $user->id : null,
            'verified_at' => $isAdmin ? now() : null,
            'last_checked_at' => $isAdmin ? now() : null,
        ]);

        foreach ($images as $index => $file) {
            $path = $this->imageService->store($file, 'places');
            PlaceImage::create([
                'place_id' => $place->id,
                'uploaded_by' => $user->id,
                'path' => $path,
                'is_primary' => $index === 0,
                'sort_order' => $index,
                'status' => $isAdmin ? PlaceImage::STATUS_APPROVED : PlaceImage::STATUS_PENDING,
                'source' => PlaceImage::SOURCE_SUBMISSION,
                'reviewed_by' => $isAdmin ? $user->id : null,
                'reviewed_at' => $isAdmin ? now() : null,
            ]);
        }

        if ($isAdmin) {
            VerificationRecord::create([
                'verifiable_type' => Place::class,
                'verifiable_id' => $place->id,
                'admin_id' => $user->id,
                'action' => 'published_directly',
                'previous_status' => null,
                'new_status' => Place::STATUS_APPROVED,
                'notes' => 'Published directly by administrator.',
            ]);
        }

        $place->refreshStats();
        $place->load(['category', 'images', 'contributor']);

        return $this->successResponse(
            new PlaceResource($place),
            $isAdmin
                ? 'Place published directly and is now live on LOCORA.'
                : 'Place submitted successfully and is pending Administrator verification.',
            201
        );
    }

    public function update(UpdatePlaceRequest $request, Place $place): JsonResponse
    {
        $this->authorize('update', $place);

        $data = $request->validated();

        if (array_key_exists('entry_fee_type', $data)) {
            if ($data['entry_fee_type'] === 'free') {
                $data['entry_fee'] = 0;
            } elseif ($data['entry_fee_type'] === 'unknown') {
                $data['entry_fee'] = null;
            }
        }

        if (array_key_exists('hours_status', $data) && $data['hours_status'] !== 'known') {
            $data['hours_status'] = 'unknown';
            $data['weekly_hours'] = null;
        }

        if (isset($data['name']) && $data['name'] !== $place->name) {
            $data['slug'] = $this->generateUniqueSlug($data['name'], $place->id);
        }

        // Non-admin edits on a verified place require re-check for data integrity.
        if (! $request->user()->isAdmin() && $place->verification_status === Place::STATUS_APPROVED) {
            $data['verification_status'] = Place::STATUS_REVERIFICATION;
        }

        $place->update($data);
        $place->refreshStats();
        $place->load(['category', 'images', 'contributor']);

        return $this->successResponse(
            new PlaceResource($place),
            'Place updated successfully.'
        );
    }

    public function destroy(Place $place): JsonResponse
    {
        $this->authorize('delete', $place);

        $place->delete();

        return $this->successResponse(null, 'Place deleted successfully.');
    }

    public function uploadImages(Request $request, Place $place): JsonResponse
    {
        $this->authorize('update', $place);

        $existingSubmissionCount = $place->images()
            ->where('source', PlaceImage::SOURCE_SUBMISSION)
            ->count();
        $remainingSlots = max(0, Place::MAX_SUBMISSION_PHOTOS - $existingSubmissionCount);

        if ($remainingSlots === 0) {
            return $this->errorResponse(
                'A maximum of 3 photographs is allowed per place or business submission. Use the Community Photo Gallery to submit additional photos.',
                422
            );
        }

        $validated = $request->validate([
            'images' => ['required', 'array', 'min:1', "max:{$remainingSlots}"],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:200'],
        ]);

        $hasPrimary = $place->images()->where('is_primary', true)->exists();
        $nextOrder = (int) ($place->images()->max('sort_order') ?? -1) + 1;
        $created = [];

        $isAdmin = $request->user()->isAdmin();
        foreach ($validated['images'] as $index => $file) {
            $path = $this->imageService->store($file, 'places');
            $created[] = PlaceImage::create([
                'place_id' => $place->id,
                'uploaded_by' => $request->user()->id,
                'path' => $path,
                'caption' => $validated['caption'] ?? null,
                'is_primary' => ! $hasPrimary && $index === 0,
                'sort_order' => $nextOrder + $index,
                'status' => $isAdmin ? PlaceImage::STATUS_APPROVED : PlaceImage::STATUS_PENDING,
                'source' => PlaceImage::SOURCE_SUBMISSION,
                'reviewed_by' => $isAdmin ? $request->user()->id : null,
                'reviewed_at' => $isAdmin ? now() : null,
            ]);
        }

        return $this->successResponse(
            PlaceImageResource::collection(collect($created)),
            'Images uploaded successfully.',
            201
        );
    }

    public function deleteImage(Place $place, PlaceImage $image): JsonResponse
    {
        $this->authorize('update', $place);

        if ($image->place_id !== $place->id) {
            return $this->errorResponse('Image does not belong to this place.', 404);
        }

        $wasPrimary = $image->is_primary;
        $this->imageService->delete($image->path);
        $image->delete();

        if ($wasPrimary) {
            $next = $place->images()->orderBy('sort_order')->first();
            $next?->update(['is_primary' => true]);
        }

        return $this->successResponse(null, 'Image removed successfully.');
    }

    public function storeEvidence(Request $request, Place $place): JsonResponse
    {
        $this->authorize('update', $place);

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['photo', 'document', 'link', 'note'])],
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'url' => ['nullable', 'url', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! $request->hasFile('file') && empty($validated['url']) && empty($validated['notes'])) {
            return $this->errorResponse('Provide at least a file, URL, or note as evidence.', 422);
        }

        $filePath = null;
        if ($request->hasFile('file')) {
            $filePath = $this->imageService->store($request->file('file'), 'evidence');
        }

        $evidence = Evidence::create([
            'verifiable_type' => Place::class,
            'verifiable_id' => $place->id,
            'submitted_by' => $request->user()->id,
            'type' => $validated['type'],
            'file_path' => $filePath,
            'url' => $validated['url'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $evidence->load('submitter');

        return $this->successResponse(
            new EvidenceResource($evidence),
            'Verification evidence submitted successfully.',
            201
        );
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'place';
        $slug = $base;
        $counter = 1;

        while (
            Place::withTrashed()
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
