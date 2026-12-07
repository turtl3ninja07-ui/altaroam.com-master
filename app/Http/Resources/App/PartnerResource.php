<?php

namespace App\Http\Resources\App;

use App\Models\LocalPartner;
use App\Support\Community\Img;
use App\Support\Discovery\GeoQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A local partner (guide, outfitter, guesthouse, tavern, transport). Report
 * taps on website / phone / email with POST /partners/{id}/clicks.
 *
 * @mixin LocalPartner
 */
class PartnerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $routeRegions = $this->relationLoaded('routeRegions') ? $this->routeRegions : collect();
        $refugeRegions = $this->relationLoaded('refugeRegions') ? $this->refugeRegions : collect();

        return [
            'id' => (int) $this->id,
            'slug' => (string) $this->slug,
            'name' => (string) $this->name,
            'category' => (string) $this->category,
            'category_label' => (string) __('partners.categories.'.$this->category),
            'tagline' => $this->tr('tagline') ?: null,
            'description' => $this->tr('description') ?: null,
            'location' => $this->tr('location') ?: null,
            'logo_url' => Img::media($this->relationLoaded('logo') ? $this->logo : null, 'medium'),
            /** Active paid placement (shown first, labelled "Sponsored"). */
            'sponsored' => $this->isSponsored(),
            'featured' => (bool) $this->featured,
            'coordinates' => GeoQuery::valid($this->latitude, $this->longitude) ? ['lat' => (float) $this->latitude, 'lng' => (float) $this->longitude] : null,
            'website' => $this->targetUrl('website'),
            'phone' => filled($this->phone) ? (string) $this->phone : null,
            'email' => filled($this->email) ? (string) $this->email : null,
            'regions' => $routeRegions->toBase()->concat($refugeRegions)->map(fn ($r) => ['slug' => (string) $r->slug, 'name' => (string) $r->tr('name')])->values()->all(),
            /** Distance from the `near` point (only with `near`). */
            'distance_km' => $this->when(isset($this->away_km), fn () => round((float) $this->away_km, 1)),
        ];
    }
}
