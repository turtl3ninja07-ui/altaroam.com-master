<?php

namespace App\Http\Resources\App;

use App\Support\Discovery\Collections;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A route collection (App\Support\Discovery\Collections array): a seasonal one generated
 * from rules (with its months) or a hand-picked one.
 *
 * @property-read array{slug: string, type: string, months: list<int>, icon: ?string, title: string, intro: string} $resource
 */
class CollectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var array{slug: string, type: string, months: list<int>, icon: ?string, title: string, intro: string, model: mixed} $c */
        $c = $this->resource;

        return [
            'slug' => $c['slug'],
            /** seasonal | curated */
            'type' => $c['type'],
            'title' => $c['title'],
            'intro' => $c['intro'] !== '' ? $c['intro'] : null,
            'icon' => $c['icon'],
            /** Months (1–12) a seasonal collection is in season; empty = all year. */
            'months' => $c['months'],
            'in_season' => Collections::isInSeason($c),
            'image' => RoutePresenter::image($c['model']?->thumbnail, 'large'),
            'routes_count' => count(Collections::routeIds($c)),
            'url' => lroute('collections.show', ['slug' => $c['slug']]),
        ];
    }
}
