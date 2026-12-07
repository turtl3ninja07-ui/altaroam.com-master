<?php

namespace App\Http\Resources\App;

use App\Models\RefugeRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A "Request a stay" submission. A request, never a confirmed booking: the
 * refuge answers by email; status is new → answered (or archived).
 *
 * @mixin RefugeRequest
 */
class StayRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $refuge = $this->relationLoaded('refuge') ? $this->refuge : null;

        return [
            'id' => (int) $this->id,
            'refuge' => $refuge ? ['id' => (int) $refuge->id, 'slug' => (string) $refuge->slug, 'title' => (string) $refuge->tr('title')] : null,
            'arrival_date' => $this->arrival_date->toDateString(),
            'departure_date' => $this->departureDate()->toDateString(),
            'nights' => (int) $this->nights,
            'people' => (int) $this->people,
            'name' => (string) $this->name,
            'email' => (string) $this->email,
            'phone' => $this->phone,
            'message' => $this->message,
            /** new | answered | archived */
            'status' => (string) $this->status,
            'status_label' => (string) __('stays.request_statuses.'.$this->status),
            'answered_at' => $this->answered_at?->toAtomString(),
            'created_at' => $this->created_at?->toAtomString(),
        ];
    }
}
