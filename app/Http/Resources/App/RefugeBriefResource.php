<?php

namespace App\Http\Resources\App;

use App\Models\Refuge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A refuge as a small card (nearby lists, search, trips, region pages).
 * `away_km` only on distance searches.
 *
 * @mixin Refuge
 */
class RefugeBriefResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Refuge $refuge */
        $refuge = $this->resource;
        $lat = is_numeric($refuge->getAttribute('latitude')) ? (float) $refuge->getAttribute('latitude') : null;
        $lng = is_numeric($refuge->getAttribute('longitude')) ? (float) $refuge->getAttribute('longitude') : null;

        return [
            'id' => (int) $refuge->id,
            'slug' => (string) $refuge->slug,
            'title' => (string) $refuge->tr('title'),
            'mountain' => $refuge->tr('mountain') ?: null,
            'elevation_m' => $refuge->elevation_m ? (int) $refuge->elevation_m : null,
            'location' => $lat !== null && $lng !== null ? ['lat' => $lat, 'lng' => $lng] : null,
            'away_km' => $this->when($refuge->getAttribute('away_km') !== null, fn () => round((float) $refuge->getAttribute('away_km'), 1)),
            'url' => lroute('refuges.show', $refuge),
        ];
    }
}
