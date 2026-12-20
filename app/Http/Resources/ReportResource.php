<?php

namespace App\Http\Resources;

use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $imageService = app(ImageUploadService::class);

        return [
            'id' => $this->id,
            'reportable_type' => class_basename($this->reportable_type),
            'reportable_id' => $this->reportable_id,
            'report_category' => $this->report_category ?? 'content',
            'reason' => $this->reason,
            'description' => $this->description,
            'current_latitude' => $this->current_latitude !== null ? (float) $this->current_latitude : null,
            'current_longitude' => $this->current_longitude !== null ? (float) $this->current_longitude : null,
            'suggested_latitude' => $this->suggested_latitude !== null ? (float) $this->suggested_latitude : null,
            'suggested_longitude' => $this->suggested_longitude !== null ? (float) $this->suggested_longitude : null,
            'suggested_address' => $this->suggested_address,
            'evidence_image_url' => $imageService->url($this->evidence_image_path),
            'coordinates_applied' => (bool) $this->coordinates_applied,
            'status' => $this->status,
            'admin_notes' => $this->admin_notes,
            'resolved_at' => $this->resolved_at?->toISOString(),
            'reporter' => $this->whenLoaded('reporter', fn () => [
                'id' => $this->reporter?->id,
                'name' => $this->reporter?->name,
                'email' => $this->reporter?->email,
            ]),
            'handler' => $this->whenLoaded('handler', fn () => $this->handler ? [
                'id' => $this->handler->id,
                'name' => $this->handler->name,
            ] : null),
            'target' => $this->whenLoaded('reportable', function () {
                if (! $this->reportable) {
                    return null;
                }
                if (isset($this->reportable->name)) {
                    return [
                        'id' => $this->reportable->id,
                        'name' => $this->reportable->name,
                        'district' => $this->reportable->district ?? null,
                        'address' => $this->reportable->address ?? null,
                        'latitude' => isset($this->reportable->latitude) ? (float) $this->reportable->latitude : null,
                        'longitude' => isset($this->reportable->longitude) ? (float) $this->reportable->longitude : null,
                        'verification_status' => $this->reportable->verification_status ?? null,
                    ];
                }
                if (isset($this->reportable->title)) {
                    return [
                        'id' => $this->reportable->id,
                        'title' => $this->reportable->title,
                        'district' => $this->reportable->district ?? null,
                    ];
                }
                return ['id' => $this->reportable->id];
            }),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
