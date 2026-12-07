<?php

namespace App\Http\Resources\App;

use App\Http\Controllers\Conditions\ConditionsController;
use App\Models\Refuge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A mountain refuge (list card). The detail endpoint adds body, contact,
 * manager, hazard alerts, local partners and the availability calendar.
 *
 * @mixin Refuge
 */
class RefugeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        [$lat, $lng] = ConditionsController::refugeCoordinates($this->resource);
        $region = $this->relationLoaded('region') ? $this->region : null;

        return [
            'id' => (int) $this->id,
            'slug' => (string) $this->slug,
            'title' => (string) $this->tr('title'),
            'mountain' => $this->tr('mountain') ?: null,
            'location' => $this->tr('location') ?: null,
            /** Altitude in metres when known. */
            'elevation_m' => ConditionsController::refugeElevation($this->resource),
            /** Altitude as entered, e.g. "1.800 μ.". */
            'elevation_text' => $this->elevation_raw ?: null,
            /** Beds as entered (free text, e.g. "40"). */
            'capacity_text' => $this->beds_raw ?: null,
            /** Operating status note, e.g. "Σε λειτουργία". */
            'status_note' => $this->tr('notes') ?: null,
            'region' => $region ? [
                'id' => (int) $region->id,
                'slug' => (string) $region->slug,
                'name' => (string) $region->tr('name'),
            ] : ($this->tr('region_name') ? ['id' => null, 'slug' => null, 'name' => (string) $this->tr('region_name')] : null),
            'coordinates' => $lat !== null ? ['lat' => $lat, 'lng' => $lng] : null,
            'accepts_requests' => (bool) $this->accepts_requests,
            /** Distance from the `near` point (only with `near`). */
            'distance_km' => $this->when(isset($this->away_km), fn () => round((float) $this->away_km, 1)),
            'url' => lroute('refuges.show', $this->resource),
        ];
    }
}
