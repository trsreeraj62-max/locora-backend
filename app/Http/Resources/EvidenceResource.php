<?php

namespace App\Http\Resources;

use App\Services\ImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EvidenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $imageService = app(ImageUploadService::class);

        return [
            'id' => $this->id,
            'type' => $this->type,
            'file_url' => $imageService->url($this->file_path),
            'url' => $this->url,
            'notes' => $this->notes,
            'submitted_by' => $this->whenLoaded('submitter', fn () => [
                'id' => $this->submitter?->id,
                'name' => $this->submitter?->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
