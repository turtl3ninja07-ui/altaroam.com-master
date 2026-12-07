<?php

namespace App\Support\Discovery;

use App\Models\Landscape;
use App\Models\Place;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RoutePoi;
use App\Models\WaterPoint;
use App\Services\Osm\Track;
use App\Support\RoutePresenter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Everything near a point (/nearby) or near a route (the "Nearby" section of
 * a route page). Distances in km; SQL haversine with a bbox prefilter.
 */
final class Nearby
{
    public const RADII = [5, 10, 25, 50, 100];

    public const DEFAULT_RADIUS = 25;

    /** Route page: other routes starting within this many km of its start. */
    public const ROUTE_RADIUS = 15;

    /** Route page: refuges within this many km of the track. */
    public const REFUGE_RADIUS = 10;

    /** Route page: villages/towns (Geo DB landscapes) within this many km of the start. */
    public const VILLAGE_RADIUS = 20;

    /** Cache key bumped by altaroam:osm-places so route pages pick up new villages. */
    public const PLACES_VERSION = 'nearby:places-version';

    // ---- /nearby ------------------------------------------------------------

    /** @return array{routes: Collection<int, Route>, refuges: Collection<int, Refuge>, water: Collection<int, WaterPoint>} */
    public static function around(float $lat, float $lng, float $km, int $limit = 40): array
    {
        $routes = GeoQuery::within(Route::query()->published()->with(['translations', 'thumbnail']), 'routes.start_lat', 'routes.start_lng', $lat, $lng, $km)
            ->limit($limit)->get();

        $refuges = GeoQuery::within(Refuge::query()->where('status', 'published')->with('translations'), 'refuges.latitude', 'refuges.longitude', $lat, $lng, $km)
            ->limit($limit)->get();

        $water = GeoQuery::within(
            WaterPoint::query()->where('water_points.status', 'published')
                ->whereIn('water_points.route_id', Route::query()->published()->select('id')),
            'water_points.latitude', 'water_points.longitude', $lat, $lng, $km,
        )->limit($limit)->get();

        return compact('routes', 'refuges', 'water');
    }

    // ---- route page ---------------------------------------------------------

    /**
     * Other routes starting nearby, refuges near the track, closest villages
     * and points of interest. Cached per route/GPX version (ids + distances).
     *
     * @return array{routes: Collection, refuges: Collection, villages: list<array{name: string, name_en: ?string, km: float}>, pois: Collection}
     */
    public static function forRoute(Route $route): array
    {
        $route->loadMissing('gpx');
        $version = ($route->updated_at?->timestamp ?? 0).'-'.($route->gpx?->updated_at?->timestamp ?? 0).'-'.Cache::get(self::PLACES_VERSION, 0);
        $data = Cache::remember("nearby:route:v2:{$route->id}:{$version}", now()->addHours(6), fn () => self::computeForRoute($route));

        $routes = self::hydrate(Route::query()->published()->with(['translations', 'thumbnail']), $data['routes']);
        $refuges = self::hydrate(Refuge::query()->where('status', 'published')->with('translations'), $data['refuges']);
        $pois = self::hydrate(RoutePoi::query(), $data['pois']);

        return ['routes' => $routes, 'refuges' => $refuges, 'villages' => $data['villages'], 'pois' => $pois];
    }

    private static function computeForRoute(Route $route): array
    {
        $track = Track::forRoute($route);
        $start = GeoQuery::valid($route->start_lat, $route->start_lng)
            ? [(float) $route->start_lat, (float) $route->start_lng]
            : $track?->start();

        if (! $start) {
            return ['routes' => [], 'refuges' => [], 'villages' => [], 'pois' => []];
        }
        [$lat, $lng] = $start;

        $routes = GeoQuery::within(Route::query()->published()->whereKeyNot($route->id), 'routes.start_lat', 'routes.start_lng', $lat, $lng, self::ROUTE_RADIUS)
            ->limit(6)->get(['routes.id'])
            ->map(fn ($r) => [(int) $r->id, round((float) $r->away_km, 1)])->all();

        $pois = GeoQuery::within(RoutePoi::query()->where('route_id', '!=', $route->id)->whereNotNull('name'), 'route_pois.lat', 'route_pois.lng', $lat, $lng, self::REFUGE_RADIUS)
            ->limit(30)->get(['route_pois.id', 'route_pois.osm_type', 'route_pois.osm_id'])
            ->unique(fn ($p) => $p->osm_type.$p->osm_id)->take(6)
            ->map(fn ($p) => [(int) $p->id, round((float) $p->away_km, 1)])->values()->all();

        return [
            'routes' => $routes,
            'refuges' => self::refugesNearTrack($track, $lat, $lng),
            'villages' => self::villages($lat, $lng),
            'pois' => $pois,
        ];
    }

    /** Refuges within REFUGE_RADIUS of the track (or of the start when there is no GPX). */
    private static function refugesNearTrack(?Track $track, float $lat, float $lng): array
    {
        if (! $track) {
            return GeoQuery::within(Refuge::query()->where('status', 'published'), 'refuges.latitude', 'refuges.longitude', $lat, $lng, self::REFUGE_RADIUS)
                ->limit(6)->get(['refuges.id'])
                ->map(fn ($r) => [(int) $r->id, round((float) $r->away_km, 1)])->all();
        }

        [$s, $w, $n, $e] = $track->bbox(self::REFUGE_RADIUS * 1000);

        return Refuge::query()->where('status', 'published')
            ->whereBetween('latitude', [$s, $n])->whereBetween('longitude', [$w, $e])
            ->get(['id', 'latitude', 'longitude'])
            ->map(fn (Refuge $r) => [(int) $r->id, round($track->locate((float) $r->latitude, (float) $r->longitude)['distance'] / 1000, 1)])
            ->filter(fn ($r) => $r[1] <= self::REFUGE_RADIUS)
            ->sortBy(fn ($r) => $r[1])->take(6)->values()->all();
    }

    /** Villages and towns from the Geo DB (landscapes), nearest first, by the centre of their box. */
    private static function villages(float $lat, float $lng): array
    {
        [$minLat, $maxLat, $minLng, $maxLng] = GeoQuery::bbox($lat, $lng, self::VILLAGE_RADIUS);

        // Geo DB entries first (editor-written names win over OSM ones with the same name)
        $landscapes = Landscape::query()
            ->whereIn('type', ['village', 'town', 'city', 'settlement', 'hamlet'])
            ->whereNotNull('north')->whereNotNull('south')->whereNotNull('east')->whereNotNull('west')
            ->where('south', '<=', $maxLat)->where('north', '>=', $minLat)
            ->where('west', '<=', $maxLng)->where('east', '>=', $minLng)
            ->get(['title', 'north', 'south', 'east', 'west'])
            ->map(fn (Landscape $l) => [
                'name' => (string) $l->title,
                'name_en' => null,
                'km' => round(GeoQuery::km($lat, $lng, ((float) $l->north + (float) $l->south) / 2, ((float) $l->east + (float) $l->west) / 2), 1),
            ]);

        $places = Place::query()
            ->whereBetween('lat', [$minLat, $maxLat])->whereBetween('lng', [$minLng, $maxLng])
            ->get(['name', 'name_en', 'lat', 'lng'])
            ->map(fn (Place $p) => [
                'name' => $p->name,
                'name_en' => $p->name_en,
                'km' => round(GeoQuery::km($lat, $lng, $p->lat, $p->lng), 1),
            ]);

        return $landscapes->concat($places)
            ->filter(fn ($v) => $v['km'] <= self::VILLAGE_RADIUS)
            ->unique(fn ($v) => Collections::normalize($v['name']))
            ->sortBy('km')->take(4)->values()->all();
    }

    /** A village's name in the current locale (OSM name:en under /en/). */
    public static function villageName(array $village): string
    {
        return app()->getLocale() === 'en' && filled($village['name_en'] ?? null) ? $village['name_en'] : $village['name'];
    }

    /** Models for cached [id, km] pairs, in the cached order, with ->away_km set. */
    private static function hydrate($query, array $pairs): Collection
    {
        if ($pairs === []) {
            return collect();
        }
        $km = collect($pairs)->mapWithKeys(fn ($p) => [$p[0] => $p[1]]);
        $models = $query->whereKey($km->keys()->all())->get()->keyBy('id');

        return $km->keys()->map(fn ($id) => $models->get($id)?->setAttribute('away_km', $km[$id]))->filter()->values();
    }

    // ---- shared presentation ------------------------------------------------

    public static function formatKm(float $km): string
    {
        $locale = app()->getLocale();

        return $km < 1
            ? number_format($km * 1000, 0, ',', '.').' m'
            : number_format($km, 1, $locale === 'el' ? ',' : '.', '').' km';
    }

    /** Plain array for JSON / Alpine (route card data). */
    public static function routeData(Route $route): array
    {
        return [
            'id' => (int) $route->id,
            'title' => RoutePresenter::title($route->tr('title')),
            'url' => lroute('routes.show', $route),
            'image' => RoutePresenter::imageUrl($route->thumbnail, 'medium_large'),
            'distance_km' => $route->distance_km !== null ? round((float) $route->distance_km, 1) : null,
            'ascent_m' => $route->ascent_m !== null ? (int) $route->ascent_m : null,
            'difficulty' => $route->difficulty ? __("common.difficulty.{$route->difficulty}") : null,
            'lat' => $route->start_lat !== null ? (float) $route->start_lat : null,
            'lng' => $route->start_lng !== null ? (float) $route->start_lng : null,
            'away_km' => isset($route->away_km) ? round((float) $route->away_km, 1) : null,
        ];
    }

    public static function refugeData(Refuge $refuge): array
    {
        return [
            'id' => (int) $refuge->id,
            'title' => (string) $refuge->tr('title'),
            'url' => lroute('refuges.show', $refuge),
            'elevation_m' => $refuge->elevation_m ? (int) $refuge->elevation_m : null,
            'mountain' => $refuge->tr('mountain') ?: null,
            'lat' => $refuge->latitude !== null ? (float) $refuge->latitude : null,
            'lng' => $refuge->longitude !== null ? (float) $refuge->longitude : null,
            'away_km' => isset($refuge->away_km) ? round((float) $refuge->away_km, 1) : null,
        ];
    }
}
