<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\PlaceResource;
use App\Http\Resources\ReportResource;
use App\Models\Event;
use App\Models\Place;
use App\Models\Report;
use App\Models\VerificationRecord;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(private NotificationService $notificationService)
    {
    }

    public function places(Request $request): JsonResponse
    {
        $query = Place::with(['category', 'images.uploader', 'contributor', 'verifier', 'evidence.submitter', 'verificationRecords.admin'])->latest();

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('verification_status', $status);
            }
        }

        if ($listingType = $request->query('listing_type')) {
            $query->where('listing_type', $listingType);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));
        $places = $query->paginate($perPage);

        return $this->paginatedResponse(
            $places,
            PlaceResource::collection($places->getCollection()),
            'Admin places retrieved successfully.'
        );
    }

    public function events(Request $request): JsonResponse
    {
        $query = Event::with(['category', 'place', 'contributor', 'verificationRecords.admin'])->latest();

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('verification_status', $status);
            }
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%");
            });
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));
        $events = $query->paginate($perPage);

        return $this->paginatedResponse(
            $events,
            EventResource::collection($events->getCollection()),
            'Admin events retrieved successfully.'
        );
    }

    public function reports(Request $request): JsonResponse
    {
        $query = Report::with(['reporter', 'handler', 'reportable'])->latest();

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($category = $request->query('category')) {
            $query->where('report_category', $category);
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));
        $reports = $query->paginate($perPage);

        return $this->paginatedResponse(
            $reports,
            ReportResource::collection($reports->getCollection()),
            'Reports retrieved successfully.'
        );
    }

    public function locationReports(Request $request): JsonResponse
    {
        $query = Report::with(['reporter', 'handler', 'reportable'])
            ->where('report_category', Report::CATEGORY_INCORRECT_LOCATION)
            ->latest();

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));
        $reports = $query->paginate($perPage);

        return $this->paginatedResponse(
            $reports,
            ReportResource::collection($reports->getCollection()),
            'Incorrect-location reports retrieved successfully.'
        );
    }

    public function updateReport(Request $request, Report $report): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                Report::STATUS_PENDING,
                Report::STATUS_UNDER_REVIEW,
                Report::STATUS_RESOLVED,
                Report::STATUS_REJECTED,
            ])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validated['status'] === Report::STATUS_REJECTED && empty($validated['admin_notes'])) {
            return $this->errorResponse('Please provide a reason when rejecting a report.', 422);
        }

        $resolvedAt = in_array($validated['status'], [Report::STATUS_RESOLVED, Report::STATUS_REJECTED], true)
            ? now()
            : null;

        $report->update([
            'status' => $validated['status'],
            'admin_notes' => $validated['admin_notes'] ?? $report->admin_notes,
            'handled_by' => $request->user()->id,
            'resolved_at' => $resolvedAt,
        ]);

        $report->load(['reporter', 'handler', 'reportable']);

        return $this->successResponse(
            new ReportResource($report),
            'Report updated successfully.'
        );
    }

    /**
     * Review an incorrect-location report and optionally apply verified suggested
     * coordinates to the destination (NEVER applied automatically on report creation).
     */
    public function updateLocationReport(Request $request, Report $report): JsonResponse
    {
        if ($report->report_category !== Report::CATEGORY_INCORRECT_LOCATION) {
            return $this->errorResponse('This report is not an incorrect-location report.', 422);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in([
                Report::STATUS_PENDING,
                Report::STATUS_UNDER_REVIEW,
                Report::STATUS_RESOLVED,
                Report::STATUS_REJECTED,
            ])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
            'apply_coordinates' => ['nullable', 'boolean'],
            'confirmed_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'confirmed_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'confirmed_address' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['status'] === Report::STATUS_REJECTED && empty($validated['admin_notes'])) {
            return $this->errorResponse('Please provide a reason when rejecting a location report.', 422);
        }

        $applied = false;
        $place = $report->reportable;

        if (
            $validated['status'] === Report::STATUS_RESOLVED
            && ! empty($validated['apply_coordinates'])
            && $place instanceof Place
        ) {
            $newLat = $validated['confirmed_latitude'] ?? $report->suggested_latitude;
            $newLng = $validated['confirmed_longitude'] ?? $report->suggested_longitude;

            if ($newLat === null || $newLng === null) {
                return $this->errorResponse('No valid coordinates are available to apply.', 422);
            }

            $oldCoords = "{$place->latitude}, {$place->longitude}";
            $updates = [
                'latitude' => (float) $newLat,
                'longitude' => (float) $newLng,
                'last_checked_at' => now(),
                'verified_by' => $request->user()->id,
            ];

            if (! empty($validated['confirmed_address'])) {
                $updates['address'] = $validated['confirmed_address'];
            } elseif (! empty($report->suggested_address)) {
                $updates['address'] = $report->suggested_address;
            }

            $place->update($updates);
            $applied = true;

            VerificationRecord::create([
                'verifiable_type' => Place::class,
                'verifiable_id' => $place->id,
                'admin_id' => $request->user()->id,
                'action' => 'location_updated',
                'previous_status' => $place->verification_status,
                'new_status' => $place->verification_status,
                'reason' => "Coordinates updated from report #{$report->id}",
                'notes' => "Old: ({$oldCoords}) -> New: ({$newLat}, {$newLng}). " . ($validated['admin_notes'] ?? ''),
            ]);
        }

        $resolvedAt = in_array($validated['status'], [Report::STATUS_RESOLVED, Report::STATUS_REJECTED], true)
            ? now()
            : null;

        $report->update([
            'status' => $validated['status'],
            'admin_notes' => $validated['admin_notes'] ?? $report->admin_notes,
            'coordinates_applied' => $applied || $report->coordinates_applied,
            'handled_by' => $request->user()->id,
            'resolved_at' => $resolvedAt,
        ]);

        if ($report->reporter_id) {
            $statusLabel = match ($validated['status']) {
                Report::STATUS_RESOLVED => $applied
                    ? 'approved and coordinates were updated'
                    : 'resolved by an administrator',
                Report::STATUS_REJECTED => 'rejected by an administrator',
                Report::STATUS_UNDER_REVIEW => 'marked under review',
                default => 'updated',
            };
            $targetName = $place instanceof Place ? $place->name : 'the destination';
            $this->notificationService->send(
                $report->reporter_id,
                'location_report_updated',
                'Location Report Update',
                "Your location report for \"{$targetName}\" was {$statusLabel}."
                    . (! empty($validated['admin_notes']) ? " Notes: {$validated['admin_notes']}" : ''),
                ['report_id' => $report->id, 'place_id' => $report->reportable_id]
            );
        }

        $report->load(['reporter', 'handler', 'reportable']);

        return $this->successResponse(
            new ReportResource($report),
            $applied
                ? 'Location report resolved and destination coordinates updated.'
                : 'Location report updated successfully.'
        );
    }
}
