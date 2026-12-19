<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReportResource;
use App\Models\Event;
use App\Models\Place;
use App\Models\Report;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    private const REPORTABLE_MAP = [
        'place' => Place::class,
        'event' => Event::class,
        'review' => Review::class,
    ];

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

        $report = Report::create([
            'reporter_id' => $request->user()->id,
            'reportable_type' => $modelClass,
            'reportable_id' => $target->id,
            'reason' => $validated['reason'],
            'description' => $validated['description'] ?? null,
            'status' => 'open',
        ]);

        $report->load('reporter');

        return $this->successResponse(
            new ReportResource($report),
            'Report submitted successfully. Our moderators will review it.',
            201
        );
    }
}
