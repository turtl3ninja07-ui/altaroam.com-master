<?php

namespace App\Support\Seo;

use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\Discovery\Collections;
use App\Support\Discovery\RegionPage;
use App\Support\RoutePresenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Region landing pages and route collections for the sitemap and llms.txt:
 * only those with published routes.
 *
 * Each entry: name (Greek), urls [el, en], text (one-line summary), lastmod, images.
 */
class Discovery
{
    public static function regions(): array
    {
        $latest = DB::table('route_route_region')
            ->join('routes', 'routes.id', '=', 'route_route_region.route_id')
            ->where('routes.status', 'published')->whereNull('routes.deleted_at')
            ->groupBy('route_region_id')
            ->selectRaw('route_region_id, max(routes.updated_at) as last_updated')
            ->pluck('last_updated', 'route_region_id');

        return RegionPage::regions()->map(fn (RouteRegion $region) => [
            'name' => $region->tr('name', 'el').(($en = $region->translationFor('en', 'name')) && $en !== $region->name ? " ({$en})" : ''),
            'urls' => [
                'el' => lroute('regions.show', ['region' => $region->slug], 'el'),
                'en' => lroute('regions.show', ['region' => $region->slug], 'en'),
            ],
            'text' => trim(__('seo.llms.region_line', ['count' => $region->routes_count], 'en').' '.Str::limit(Llms::plain($region->tr('intro', 'el') ?: $region->tr('description', 'el')), 160)),
            'lastmod' => isset($latest[$region->id]) ? Carbon::parse($latest[$region->id]) : null,
            'images' => array_values(array_filter([RoutePresenter::imageUrl($region->hero)])),
            'model' => $region,
        ])->values()->all();
    }

    public static function collections(): array
    {
        $lastmod = Route::query()->published()->max('updated_at');

        return Collections::all()
            ->filter(fn (array $c) => Collections::routeIds($c) !== [])
            ->map(fn (array $c) => [
                'name' => $c['type'] === 'seasonal' && ! $c['model']
                    ? __("collections.items.{$c['slug']}.title", [], 'el').' ('.__("collections.items.{$c['slug']}.title", [], 'en').')'
                    : $c['title'],
                'urls' => [
                    'el' => lroute('collections.show', ['slug' => $c['slug']], 'el'),
                    'en' => lroute('collections.show', ['slug' => $c['slug']], 'en'),
                ],
                'text' => __('seo.llms.collection_line', ['count' => count(Collections::routeIds($c))], 'en'),
                'lastmod' => $lastmod ? Carbon::parse($lastmod) : null,
                'images' => array_values(array_filter([RoutePresenter::imageUrl($c['model']?->thumbnail)])),
            ])->values()->all();
    }
}
