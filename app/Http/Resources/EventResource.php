<?php

namespace App\Http\Resources;

use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $imageService = app(ImageUploadService::class);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'district' => $this->district,
            'location_name' => $this->location_name,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'entry_fee' => $this->entry_fee !== null ? (float) $this->entry_fee : 0.0,
            'contact_phone' => $this->contact_phone,
            'accessibility_details' => [
                'level' => $this->accessibility_level ?? 'not_sure',
                'ramp' => $this->wheelchair_ramp ?? 'not_sure',
                'lift' => $this->wheelchair_lift ?? 'not_sure',
                'accessible_toilet' => $this->accessible_toilet ?? 'not_sure',
                'accessible_parking' => $this->accessible_parking ?? 'not_sure',
                'step_free_entrance' => $this->step_free_entrance ?? 'not_sure',
                'accessible_seating' => $this->accessible_seating ?? 'not_sure',
                'notes' => $this->accessibility_notes,
                'verification_status' => $this->accessibility_verification_status ?? 'unverified',
                'verification_notes' => $this->accessibility_verification_notes,
                'verified_at' => $this->accessibility_verified_at?->toISOString(),
            ],
            'image_url' => $imageService->url($this->image_path),
            'timeline_status' => $this->timeline_status,
            'verification_status' => $this->verification_status,
            'verification_label' => $this->verification_label,
            'rejection_reason' => $this->rejection_reason,
            'correction_notes' => $this->correction_notes,
            'contributor_response' => $this->contributor_response,
            'verified_at' => $this->verified_at?->toISOString(),
            'is_recommended' => (bool) $this->is_recommended,
            'place' => $this->whenLoaded('place', fn () => $this->place ? [
                'id' => $this->place->id,
                'name' => $this->place->name,
                'slug' => $this->place->slug,
            ] : null),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'contributor' => $this->whenLoaded('contributor', fn () => [
                'id' => $this->contributor?->id,
                'name' => $this->contributor?->name,
            ]),
            'verification_history' => VerificationRecordResource::collection($this->whenLoaded('verificationRecords')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
