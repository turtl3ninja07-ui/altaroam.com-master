<?php

namespace App\Support\Discovery;

use App\Models\ProtectedArea;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\Maps\TrackGeometry;
use App\Support\RoutePresenter;
use App\Support\Seo\Llms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Data of a region landing page: its published routes (incl. sub-regions),
 * refuges (same-named refuge region or near the routes), protected areas the
 * routes cross, map GeoJSON and the FAQ (editor-written + generated).
 */
final class RegionPage
{
    /** Refuges this close to a region route's start count as "in the region". */
    public const REFUGE_RADIUS = 12;

    /** Regions that have at least one published route (with their route counts), ordered. */
    public static function regions(): Collection
    {
        $counts = DB::table('route_route_region')
            ->join('routes', 'routes.id', '=', 'route_route_region.route_id')
            ->where('routes.status', 'published')->whereNull('routes.deleted_at')
            ->groupBy('route_region_id')
            ->selectRaw('route_region_id, count(*) as routes_total')
            ->pluck('routes_total', 'route_region_id');

        return RouteRegion::query()->with(['translations', 'hero'])->orderBy('sort')->orderBy('name')->get()
            ->each(fn (RouteRegion $r) => $r->setAttribute('routes_count', (int) ($counts[$r->id] ?? 0)))
            ->filter(fn (RouteRegion $r) => $r->routes_count > 0)->values();
    }

    /** Region ids including descendants. */
    public static function regionIds(RouteRegion $region): array
    {
        $ids = [$region->id];
        $frontier = [$region->id];
        for ($depth = 0; $frontier && $depth < 5; $depth++) {
            $frontier = RouteRegion::whereIn('parent_id', $frontier)->pluck('id')->all();
            $ids = array_merge($ids, $frontier);
        }

        return array_values(array_unique($ids));
    }

    public static function routesQuery(RouteRegion $region): Builder
    {
        $ids = self::regionIds($region);

        return Route::query()->published()
            ->whereHas('regions', fn (Builder $q) => $q->whereIn('route_regions.id', $ids));
    }

    public static function routes(RouteRegion $region): Collection
    {
        return self::routesQuery($region)->with(['translations', 'thumbnail'])
            ->orderByDesc('published_at')->orderByDesc('id')->get();
    }

    /** Refuges of the same-named refuge region, plus those near any region route's start. */
    public static function refuges(RouteRegion $region, Collection $routes): Collection
    {
        $names = collect([$region->name, $region->tr('name', 'en')])->filter()->map(fn ($n) => Collections::normalize($n))->all();
        // Refuge regions are a separate taxonomy: match by slug or by name (accent/case-insensitive)
        $ids = Refuge::query()->where('status', 'published')->with('region')->whereNotNull('refuge_region_id')->get(['id', 'refuge_region_id'])
            ->filter(fn (Refuge $r) => $r->region && ($r->region->slug === $region->slug || in_array(Collections::normalize($r->region->name), $names, true)))
            ->pluck('id');
        foreach ($routes->filter(fn (Route $r) => GeoQuery::valid($r->start_lat, $r->start_lng))->take(40) as $route) {
            $ids = $ids->merge(GeoQuery::within(Refuge::query()->where('status', 'published'), 'refuges.latitude', 'refuges.longitude', (float) $route->start_lat, (float) $route->start_lng, self::REFUGE_RADIUS)
                ->limit(10)->pluck('refuges.id'));
        }

        return Refuge::query()->with('translations')->whereKey($ids->unique()->all())
            ->orderByDesc('elevation_m')->orderBy('title')->limit(24)->get();
    }

    public static function protectedAreas(Collection $routes): Collection
    {
        if ($routes->isEmpty()) {
            return collect();
        }

        return ProtectedArea::query()
            ->whereIn('id', DB::table('protected_area_route')->whereIn('route_id', $routes->modelKeys())->select('protected_area_id'))
            ->orderByRaw("FIELD(kind, 'national_park', 'protected_area', 'nature_reserve')")->orderBy('name')
            ->get(['id', 'name', 'name_en', 'kind', 'designation', 'osm_type', 'osm_id', 'website']);
    }

    /** FeatureCollection: simplified tracks (or starts) of the routes + refuges. Cached per content version. */
    public static function geojson(RouteRegion $region): array
    {
        $routes = self::routesQuery($region)->with(['translations', 'gpx'])->get();
        $version = md5($routes->map(fn ($r) => $r->id.':'.$r->updated_at?->timestamp.':'.$r->gpx?->updated_at?->timestamp)->implode(',').app()->getLocale());

        return Cache::remember("region-map:v1:{$region->id}:{$version}", now()->addHours(6), function () use ($region, $routes) {
            $features = [];
            foreach ($routes as $route) {
                $title = RoutePresenter::title($route->tr('title'));
                $popup = '<strong>'.e($title).'</strong><a href="'.e(lroute('routes.show', $route)).'">'.e(__('regions.view_route')).' →</a>';
                $segments = ($xml = $route->gpx?->contents()) ? TrackGeometry::fromGpx($xml, 0.0003) : [];
                if ($segments) {
                    $features[] = ['type' => 'Feature', 'geometry' => count($segments) === 1
                        ? ['type' => 'LineString', 'coordinates' => $segments[0]]
                        : ['type' => 'MultiLineString', 'coordinates' => $segments], 'properties' => ['kind' => 'track']];
                    $features[] = ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => $segments[0][0]], 'properties' => ['kind' => 'start', 'popup' => $popup]];
                } elseif (GeoQuery::valid($route->start_lat, $route->start_lng)) {
                    $features[] = ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [(float) $route->start_lng, (float) $route->start_lat]], 'properties' => ['kind' => 'start', 'popup' => $popup]];
                }
            }
            foreach (self::refuges($region, $routes) as $refuge) {
                if (GeoQuery::valid($refuge->latitude, $refuge->longitude)) {
                    $features[] = ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [(float) $refuge->longitude, (float) $refuge->latitude]],
                        'properties' => ['kind' => 'refuge', 'popup' => '<strong>'.e($refuge->tr('title')).'</strong><a href="'.e(lroute('refuges.show', $refuge)).'">'.e(__('regions.view_refuge')).' →</a>']];
                }
            }

            return ['type' => 'FeatureCollection', 'features' => $features];
        });
    }

    /**
     * Editor FAQ (blocks separated by a blank line: first line = question,
     * rest = answer) followed by questions answered from the data.
     *
     * @return list<array{q: string, a: string}>
     */
    public static function faq(RouteRegion $region, Collection $routes, Collection $refuges): array
    {
        $faq = self::parseFaq((string) $region->tr('faq'));
        $name = $region->tr('name');

        if ($routes->isNotEmpty()) {
            $easy = $routes->where('difficulty', 'easy')->count();
            $faq[] = [
                'q' => __('regions.faq.how_many_q', ['region' => $name]),
                'a' => trans_choice('regions.faq.how_many_a', $routes->count(), ['count' => $routes->count(), 'region' => $name, 'easy' => $easy]),
            ];
            $shortest = $routes->filter(fn ($r) => $r->distance_km)->sortBy('distance_km')->first();
            $longest = $routes->filter(fn ($r) => $r->distance_km)->sortByDesc('distance_km')->first();
            if ($shortest && $longest && $shortest->id !== $longest->id) {
                $faq[] = [
                    'q' => __('regions.faq.length_q', ['region' => $name]),
                    'a' => __('regions.faq.length_a', [
                        'short' => RoutePresenter::title($shortest->tr('title')), 'short_km' => self::km($shortest->distance_km),
                        'long' => RoutePresenter::title($longest->tr('title')), 'long_km' => self::km($longest->distance_km),
                    ]),
                ];
            }
        }
        if (filled($season = Llms::plain($region->tr('best_season')))) {
            $faq[] = ['q' => __('regions.faq.season_q', ['region' => $name]), 'a' => $season];
        }
        if ($refuges->isNotEmpty()) {
            $faq[] = [
                'q' => __('regions.faq.refuges_q', ['region' => $name]),
                'a' => __('regions.faq.refuges_a', ['list' => $refuges->take(6)->map(fn ($r) => $r->tr('title'))->implode(', ')]),
            ];
        }

        return collect($faq)->unique('q')->values()->all();
    }

    /** @return list<array{q: string, a: string}> */
    public static function parseFaq(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R\s*\R/u', trim(str_replace("\r", '', $text))) as $block) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $block)), 'strlen'));
            if (count($lines) >= 2) {
                $out[] = ['q' => Llms::plain(array_shift($lines)), 'a' => Llms::plain(implode(' ', $lines))];
            }
        }

        return $out;
    }

    public static function km(float|int|null $km): string
    {
        return $km === null ? '—' : rtrim(rtrim(number_format((float) $km, 1, app()->getLocale() === 'el' ? ',' : '.', ''), '0'), ',.');
    }
}
