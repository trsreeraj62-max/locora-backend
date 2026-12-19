<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TripPlaceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'place_id' => $this->place_id,
            'day_number' => (int) $this->day_number,
            'visit_order' => (int) $this->visit_order,
            'planned_time' => $this->planned_time,
            'notes' => $this->notes,
            'place' => new PlaceMapMarkerResource($this->whenLoaded('place')),
        ];
    }
}
