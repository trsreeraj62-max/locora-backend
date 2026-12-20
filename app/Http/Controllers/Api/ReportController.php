<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReportResource;
use App\Models\Event;
use App\Models\Place;
use App\Models\PlaceImage;
use App\Models\Report;
use App\Models\Review;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    private const REPORTABLE_MAP = [
        'place' => Place::class,
        'event' => Event::class,
        'review' => Review::class,
        'photo' => PlaceImage::class,
    ];

    public function __construct(private ImageUploadService $imageService)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reportable_type' => ['required', 'string', Rule::in(array_keys(self::REPORTABLE_MAP))],
            'reportable_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $modelClass = self::REPORTABLE_MAP[$validated['reportable_type']];
        $target = $modelClass::find($validated['reportable_id']);

        if (! $target) {
            return $this->errorResponse('Reported item does not exist.', 404);
        }

        $category = $validated['reportable_type'] === 'photo'
            ? Report::CATEGORY_PHOTO
            : Report::CATEGORY_CONTENT;

        $report = Report::create([
            'reporter_id' => $request->user()->id,
            'reportable_type' => $modelClass,
            'reportable_id' => $target->id,
            'report_category' => $category,
            'reason' => $validated['reason'],
            'description' => $validated['description'] ?? null,
            'status' => Report::STATUS_PENDING,
        ]);

        $report->load('reporter');

        return $this->successResponse(
            new ReportResource($report),
            'Report submitted successfully. An administrator will review it shortly.',
            201
        );
    }

    /**
     * Submit an incorrect-location report for a destination.
     * NEVER modifies the destination's coordinates automatically.
     */
    public function storeLocationReport(Request $request, Place $place): JsonResponse
    {
        $validated = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'suggested_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'suggested_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'suggested_address' => ['nullable', 'string', 'max:255'],
            'evidence_photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $hasLat = isset($validated['suggested_latitude']);
        $hasLng = isset($validated['suggested_longitude']);
        if ($hasLat !== $hasLng) {
            return $this->errorResponse('Provide both suggested latitude and longitude together.', 422);
        }

        if (! $hasLat && empty($validated['suggested_address'])) {
            return $this->errorResponse('Provide suggested map coordinates or a corrected address.', 422);
        }

        // Prevent duplicate open reports from the same user for the same destination.
        $duplicate = Report::where('reporter_id', $request->user()->id)
            ->where('reportable_type', Place::class)
            ->where('reportable_id', $place->id)
            ->where('report_category', Report::CATEGORY_INCORRECT_LOCATION)
            ->whereIn('status', [Report::STATUS_PENDING, Report::STATUS_UNDER_REVIEW])
            ->exists();

        if ($duplicate) {
            return $this->errorResponse(
                'You already have an open incorrect-location report for this destination pending administrator review.',
                409
            );
        }

        $evidencePath = null;
        if ($request->hasFile('evidence_photo')) {
            $evidencePath = $this->imageService->store($request->file('evidence_photo'), 'location-reports');
        }

        $report = Report::create([
            'reporter_id' => $request->user()->id,
            'reportable_type' => Place::class,
            'reportable_id' => $place->id,
            'report_category' => Report::CATEGORY_INCORRECT_LOCATION,
            'reason' => 'Incorrect map location',
            'description' => $validated['description'],
            'current_latitude' => $place->latitude,
            'current_longitude' => $place->longitude,
            'suggested_latitude' => $validated['suggested_latitude'] ?? null,
            'suggested_longitude' => $validated['suggested_longitude'] ?? null,
            'suggested_address' => $validated['suggested_address'] ?? null,
            'evidence_image_path' => $evidencePath,
            'coordinates_applied' => false,
            'status' => Report::STATUS_PENDING,
        ]);

        $report->load(['reporter', 'reportable']);

        return $this->successResponse(
            new ReportResource($report),
            'Incorrect location report submitted. No coordinates will change until an administrator verifies it.',
            201
        );
    }

    public function myLocationReports(Request $request): JsonResponse
    {
        $reports = Report::with(['reportable', 'handler'])
            ->where('reporter_id', $request->user()->id)
            ->where('report_category', Report::CATEGORY_INCORRECT_LOCATION)
            ->latest()
            ->paginate(20);

        return $this->paginatedResponse(
            $reports,
            ReportResource::collection($reports->getCollection()),
            'Your location reports retrieved successfully.'
        );
    }
}
