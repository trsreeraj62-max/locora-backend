<?php

namespace App\Http\Resources;

use App\Services\OpeningHoursService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hoursService = app(OpeningHoursService::class);
        $openStatus = $hoursService->computeStatus($this->hours_status, $this->weekly_hours);

        return [
            'id' => $this->id,
            'listing_type' => $this->listing_type,
            'name' => $this->name,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'state' => $this->state ?? 'Kerala',
            'district' => $this->district,
            'location_id' => $this->location_id,
            'area' => $this->area,
            'locality' => $this->locality,
            'local_body_type' => $this->local_body_type,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'distance_km' => isset($this->distance_km) ? round((float) $this->distance_km, 2) : null,
            'entry_fee_type' => $this->entry_fee_type ?? 'unknown',
            'entry_fee' => $this->entry_fee !== null ? (float) $this->entry_fee : null,
            'opening_hours' => $this->opening_hours,
            'hours_status' => $this->hours_status ?? 'unknown',
            'weekly_hours' => $this->weekly_hours,
            'open_status' => $openStatus,
            'facilities' => $this->facilities ?? [],
            'suitable_activities' => $this->suitable_activities ?? [],
            'visitor_instructions' => $this->visitor_instructions,
            'additional_info' => $this->additional_info,
            'category_details' => $this->category_details ?? [],
            'best_time_to_visit' => $this->best_time_to_visit,
            'visit_duration' => $this->visit_duration,
            'accessibility' => $this->accessibility,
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
            'parking_info' => $this->parking_info,
            'contact_phone' => $this->contact_phone,
            'contact_email' => $this->contact_email,
            'website' => $this->website,
            'price_range' => $this->price_range,
            'verification_status' => $this->verification_status,
            'verification_label' => $this->verification_label,
            'data_source' => $this->external_source
                ? $this->data_source
                : ($this->verification_status === 'approved' ? 'admin_verified' : 'contributor_submitted'),
            'external_source' => $this->external_source,
            'external_id' => $this->external_id,
            'freshness_status' => $this->evaluateFreshnessStatus(),
            'rejection_reason' => $this->rejection_reason,
            'correction_notes' => $this->correction_notes,
            'contributor_response' => $this->contributor_response,
            'verified_at' => $this->verified_at?->toISOString(),
            'last_checked_at' => $this->last_checked_at?->toISOString(),
            'avg_rating' => (float) $this->avg_rating,
            'reviews_count' => (int) $this->reviews_count,
            'visits_count' => (int) $this->visits_count,
            'saves_count' => (int) $this->saves_count,
            'is_featured' => (bool) $this->is_featured,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'contributor' => $this->whenLoaded('contributor', fn () => [
                'id' => $this->contributor?->id,
                'name' => $this->contributor?->name,
                'district' => $this->contributor?->district,
            ]),
            'verifier' => $this->whenLoaded('verifier', fn () => $this->verifier ? [
                'id' => $this->verifier->id,
                'name' => $this->verifier->name,
            ] : null),
            'images' => PlaceImageResource::collection(
                $this->whenLoaded('images', fn () => $this->images, $this->whenLoaded('approvedImages'))
            ),
            'evidence' => EvidenceResource::collection($this->whenLoaded('evidence')),
            'verification_history' => VerificationRecordResource::collection($this->whenLoaded('verificationRecords')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
