<?php

namespace App\Http\Resources\App;

use App\Models\RouteRegion;
use App\Support\AppApi\Text;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A hiking region ("Hiking in Peloponnese"). `routes_count` counts published routes
 * including sub-regions on the detail, direct ones on the list.
 *
 * @mixin RouteRegion
 */
class RegionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var RouteRegion $region */
        $region = $this->resource;

        return [
            'id' => (int) $region->id,
            'slug' => (string) $region->slug,
            'name' => (string) $region->tr('name'),
            'parent_id' => $region->parent_id ? (int) $region->parent_id : null,
            'summary' => RoutePresenter::words($region->tr('intro') ?: $region->tr('description'), 40) ?: null,
            'image' => RoutePresenter::image($region->hero, 'large') ?? RoutePresenter::image($region->hero),
            'routes_count' => (int) ($region->getAttribute('routes_count') ?? 0),
            'url' => lroute('regions.show', $region),
            'map_url' => route('app.v1.regions.map', $region->slug),
        ];
    }

    /** Detail extras: texts, FAQ and sub-regions (built by the controller with RegionPage). */
    public static function texts(RouteRegion $region): array
    {
        return [
            'intro' => Text::both($region->tr('intro')),
            'description' => Text::both($region->tr('description')),
            'best_season' => Text::both($region->tr('best_season')),
            'getting_there' => Text::both($region->tr('getting_there')),
        ];
    }
}
