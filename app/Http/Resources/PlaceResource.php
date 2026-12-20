<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'listing_type' => $this->listing_type,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'district' => $this->district,
            'address' => $this->address,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'distance_km' => isset($this->distance_km) ? round((float) $this->distance_km, 2) : null,
            'entry_fee' => $this->entry_fee !== null ? (float) $this->entry_fee : 0.0,
            'opening_hours' => $this->opening_hours,
            'facilities' => $this->facilities ?? [],
            'best_time_to_visit' => $this->best_time_to_visit,
            'contact_phone' => $this->contact_phone,
            'contact_email' => $this->contact_email,
            'website' => $this->website,
            'price_range' => $this->price_range,
            'verification_status' => $this->verification_status,
            'verification_label' => $this->verification_label,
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
