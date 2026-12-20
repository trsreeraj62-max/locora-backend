<?php

namespace App\Http\Resources;

use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlaceMapMarkerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $imageCollection = $this->relationLoaded('approvedImages')
            ? $this->approvedImages
            : ($this->relationLoaded('images') ? $this->images : null);
        $primaryImage = $imageCollection?->first();
        $imageService = app(ImageUploadService::class);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'listing_type' => $this->listing_type,
            'district' => $this->district,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'distance_km' => isset($this->distance_km) ? round((float) $this->distance_km, 2) : null,
            'avg_rating' => (float) $this->avg_rating,
            'verification_status' => $this->verification_status,
            'verification_label' => $this->verification_label,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category?->id,
                'name' => $this->category?->name,
                'slug' => $this->category?->slug,
                'icon' => $this->category?->icon,
            ]),
            'thumbnail_url' => $primaryImage ? $imageService->url($primaryImage->path) : null,
        ];
    }
}
