<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\PlaceResource;
use App\Http\Resources\ReportResource;
use App\Http\Resources\UserResource;
use App\Models\Event;
use App\Models\Place;
use App\Models\Report;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function places(Request $request): JsonResponse
    {
        $query = Place::with(['category', 'images', 'contributor', 'verifier'])->latest();

        if ($status = $request->query('status')) {
            $query->where('verification_status', $status);
        }

        if ($listingType = $request->query('listing_type')) {
            $query->where('listing_type', $listingType);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('district', 'like', "%{$search}%");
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
        $query = Event::with(['category', 'place', 'contributor'])->latest();

        if ($status = $request->query('status')) {
            $query->where('verification_status', $status);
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
        $query = Report::with(['reporter', 'handler'])->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(50, max(1, (int) $request->query('per_page', 15)));
        $reports = $query->paginate($perPage);

        return $this->paginatedResponse(
            $reports,
            ReportResource::collection($reports->getCollection()),
            'Reports retrieved successfully.'
        );
    }

    public function updateReport(Request $request, Report $report): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'reviewing', 'resolved', 'dismissed'])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $resolvedAt = in_array($validated['status'], ['resolved', 'dismissed'], true)
            ? now()
            : null;

        $report->update([
            'status' => $validated['status'],
            'admin_notes' => $validated['admin_notes'] ?? $report->admin_notes,
            'handled_by' => $request->user()->id,
            'resolved_at' => $resolvedAt,
        ]);

        $report->load(['reporter', 'handler']);

        return $this->successResponse(
            new ReportResource($report),
            'Report updated successfully.'
        );
    }

    public function moderators(): JsonResponse
    {
        $moderators = User::with('role')
            ->whereHas('role', fn ($q) => $q->whereIn('slug', [Role::MODERATOR, Role::ADMIN]))
            ->latest()
            ->get();

        return $this->successResponse(
            UserResource::collection($moderators),
            'Moderators retrieved successfully.'
        );
    }
}
