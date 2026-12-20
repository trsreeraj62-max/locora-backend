<?php

namespace App\Http\Resources;

use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlaceImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $imageService = app(ImageUploadService::class);
        $typeLabel = match ($this->contribution_type ?? 'place') {
            'business' => 'Business photograph',
            'event' => 'Event photograph',
            'general' => 'General destination photograph',
            default => 'Place photograph',
        };

        return [
            'id' => $this->id,
            'place_id' => $this->place_id,
            'event_id' => $this->event_id,
            'url' => $imageService->url($this->path),
            'path' => $this->path,
            'caption' => $this->caption,
            'is_primary' => (bool) $this->is_primary,
            'sort_order' => (int) $this->sort_order,
            'status' => $this->status ?? 'approved',
            'source' => $this->source ?? 'submission',
            'contribution_type' => $this->contribution_type ?? 'place',
            'contribution_type_label' => $typeLabel,
            'rejection_reason' => $this->when(
                $request->user('sanctum')?->isAdmin() || $request->user('sanctum')?->id === $this->uploaded_by,
                $this->rejection_reason
            ),
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'uploader' => $this->whenLoaded('uploader', fn () => $this->uploader ? [
                'id' => $this->uploader->id,
                'name' => $this->uploader->name,
            ] : null),
            'place' => $this->whenLoaded('place', fn () => $this->place ? [
                'id' => $this->place->id,
                'name' => $this->place->name,
                'slug' => $this->place->slug,
                'district' => $this->place->district,
                'listing_type' => $this->place->listing_type,
            ] : null),
            'event' => $this->whenLoaded('event', fn () => $this->event ? [
                'id' => $this->event->id,
                'title' => $this->event->title,
                'slug' => $this->event->slug,
                'district' => $this->event->district,
            ] : null),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
