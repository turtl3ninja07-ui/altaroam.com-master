<?php

namespace App\Http\Resources\App;

use App\Models\RouteRegion;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * A route region the user follows (new published routes there are emailed).
 *
 * @mixin RouteRegion
 */
class CommunityRegionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'slug' => (string) $this->slug,
            'name' => (string) $this->tr('name'),
            'image_url' => $this->relationLoaded('hero') ? RoutePresenter::imageUrl($this->hero, 'medium') : null,
            'following' => true,
            'followed_at' => $this->followed_at ? Carbon::parse($this->followed_at)->toAtomString() : null,
            'url' => lroute('regions.show', ['region' => $this->slug]),
        ];
    }
}
