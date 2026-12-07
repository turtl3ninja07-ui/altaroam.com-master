<?php

namespace App\Support\OpenData;

use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\WaterPoint;
use App\Support\Maps\TrackGeometry;
use App\Support\RoutePresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Public JSON shapes of the open data API. Only call these with published models. */
class Transformers
{
    public static function route(Route $route, string $locale): array
    {
        $osm = self::isOsmRoute($route);
        $hasGpx = (bool) $route->gpx?->path;

        return [
            'id' => $route->id,
            'slug' => $route->slug,
            'title' => RoutePresenter::title($route->tr('title', $locale)),
            'summary' => self::text($route->tr('overview', $locale) ?: $route->tr('excerpt', $locale), 60),
            'distance_km' => $route->distance_km !== null ? round((float) $route->distance_km, 2) : null,
            'duration_minutes' => $route->duration_minutes !== null ? (int) $route->duration_minutes : null,
            'ascent_m' => $route->ascent_m !== null ? (int) $route->ascent_m : null,
            'descent_m' => $route->descent_m !== null ? (int) $route->descent_m : null,
            'max_altitude_m' => $route->max_altitude_m !== null ? (int) $route->max_altitude_m : ($route->gpx_max_ele !== null ? (int) $route->gpx_max_ele : null),
            'difficulty' => in_array($route->difficulty, ['easy', 'moderate', 'hard'], true) ? $route->difficulty : null,
            'activity' => $route->primary_activity ?: null,
            'format' => $route->format === 'multi_day' ? 'multi_day' : 'single',
            'total_days' => $route->format === 'multi_day' && $route->total_days ? (int) $route->total_days : null,
            'source' => in_array($route->source, ['official', 'certified'], true) ? $route->source : 'community',
            'trail_status' => $route->trail_status ?: 'unknown',
            'regions' => $route->regions->map(fn (RouteRegion $r) => ['slug' => $r->slug, 'name' => $r->tr('name', $locale)])->values()->all(),
            'start' => $route->start_lat !== null && $route->start_lng !== null
                ? ['lat' => (float) $route->start_lat, 'lng' => (float) $route->start_lng] : null,
            'image' => RoutePresenter::imageUrl($route->thumbnail, 'large') ?? RoutePresenter::imageUrl($route->thumbnail),
            'published_at' => OpenData::iso($route->published_at),
            'updated_at' => OpenData::iso($route->updated_at),
            'osm_derived' => $osm,
            'licence' => OpenData::licence($osm),
            'links' => [
                'self' => route('api.v1.routes.show', $route->slug),
                'html' => ['el' => lroute('routes.show', $route, 'el'), 'en' => lroute('routes.show', $route, 'en')],
                'geojson' => route('api.v1.routes.geojson', $route->slug),
                'gpx' => $hasGpx ? route('api.v1.routes.gpx', $route->slug) : null,
                'embed' => route('embed.routes', $route->slug),
            ],
        ];
    }

    /** Detail: list shape + longer texts, bbox and the GeoJSON FeatureCollection. */
    public static function routeDetail(Route $route, string $locale): array
    {
        $geojson = self::routeGeoJson($route, $locale);

        return self::route($route, $locale) + [
            'description' => self::text($route->tr('description', $locale)),
            'season' => self::text($route->tr('season', $locale)),
            'location' => self::text($route->tr('location', $locale)),
            'start_point' => self::text($route->tr('start_point', $locale)),
            'end_point' => self::text($route->tr('end_point', $locale)),
            'bbox' => $geojson['bbox'] ?? null,
            'geojson' => $geojson,
        ];
    }

    /** Track + start/finish + water points + OSM points of interest. */
    public static function routeGeoJson(Route $route, string $locale): array
    {
        $features = [];
        $osmRoute = self::isOsmRoute($route);
        $segments = ($xml = $route->gpx?->contents()) ? TrackGeometry::fromGpx($xml) : [];
        $title = RoutePresenter::title($route->tr('title', $locale));

        if ($segments) {
            $features[] = self::feature(count($segments) === 1
                ? ['type' => 'LineString', 'coordinates' => $segments[0]]
                : ['type' => 'MultiLineString', 'coordinates' => $segments], [
                    'kind' => 'track', 'route' => $route->slug, 'name' => $title,
                    'licence' => $osmRoute ? OpenData::osmLicence()['name'] : OpenData::contentLicence()['name'],
                ]);
            $first = $segments[0][0];
            $lastSegment = $segments[array_key_last($segments)];
            $features[] = self::feature(['type' => 'Point', 'coordinates' => $first], ['kind' => 'start', 'name' => self::text($route->tr('start_point', $locale))]);
            $features[] = self::feature(['type' => 'Point', 'coordinates' => $lastSegment[array_key_last($lastSegment)]], ['kind' => 'end', 'name' => self::text($route->tr('end_point', $locale))]);
        } elseif ($route->start_lat !== null && $route->start_lng !== null) {
            $features[] = self::feature(['type' => 'Point', 'coordinates' => [(float) $route->start_lng, (float) $route->start_lat]], ['kind' => 'start', 'name' => self::text($route->tr('start_point', $locale))]);
        }

        $route->waterPoints()->where('status', 'published')->whereNotNull('latitude')->get()
            ->each(function (WaterPoint $w) use (&$features) {
                $features[] = self::waterFeature($w);
            });

        if (Schema::hasTable('route_pois')) {
            foreach (DB::table('route_pois')->where('route_id', $route->id)->whereNotNull('lat')->orderBy('distance_along_m')->get() as $poi) {
                $features[] = self::feature(['type' => 'Point', 'coordinates' => [(float) $poi->lng, (float) $poi->lat]], [
                    'kind' => 'poi', 'type' => $poi->type,
                    'name' => ($locale === 'en' ? $poi->name_en : null) ?: $poi->name,
                    'ele' => $poi->ele !== null ? (int) $poi->ele : null,
                    'osm' => $poi->osm_type && $poi->osm_id ? "{$poi->osm_type}/{$poi->osm_id}" : null,
                    'licence' => OpenData::osmLicence()['name'],
                ]);
            }
        }

        $collection = ['type' => 'FeatureCollection', 'features' => $features];
        if ($bbox = self::bboxOf($features)) {
            $collection = ['type' => 'FeatureCollection', 'bbox' => $bbox, 'features' => $features];
        }

        return $collection;
    }

    public static function refuge(Refuge $refuge, string $locale): array
    {
        $osm = $refuge->coordinates_source === 'osm';

        return [
            'id' => $refuge->id,
            'slug' => $refuge->slug,
            'title' => RoutePresenter::title($refuge->tr('title', $locale)),
            'mountain' => self::text($refuge->tr('mountain', $locale)),
            'location' => self::text($refuge->tr('location', $locale)),
            'elevation_m' => $refuge->elevation_m !== null ? (int) $refuge->elevation_m : null,
            'beds' => self::text($refuge->beds_raw),
            'contact' => self::text($refuge->tr('contact_info', $locale)),
            'notes' => self::text($refuge->tr('notes', $locale)),
            'region' => $refuge->region ? ['slug' => $refuge->region->slug, 'name' => $refuge->region->tr('name', $locale)] : null,
            'location_point' => $refuge->latitude !== null && $refuge->longitude !== null
                ? ['lat' => (float) $refuge->latitude, 'lng' => (float) $refuge->longitude] : null,
            'coordinates_source' => $refuge->coordinates_source ?: null,
            'osm' => $refuge->osm_type && $refuge->osm_id ? "{$refuge->osm_type}/{$refuge->osm_id}" : null,
            'updated_at' => OpenData::iso($refuge->updated_at),
            'osm_derived' => $osm,
            'licence' => OpenData::licence($osm),
            'links' => [
                'self' => route('api.v1.refuges.show', $refuge->slug),
                'html' => ['el' => lroute('refuges.show', $refuge, 'el'), 'en' => lroute('refuges.show', $refuge, 'en')],
                'embed' => route('embed.refuges', $refuge->slug),
            ],
        ];
    }

    public static function refugeFeature(Refuge $refuge, string $locale): array
    {
        $data = self::refuge($refuge, $locale);

        return self::feature(
            ['type' => 'Point', 'coordinates' => [(float) $refuge->longitude, (float) $refuge->latitude]],
            ['kind' => 'refuge', 'licence' => $data['licence']['geometry']['name']] + collect($data)->except(['location_point', 'licence'])->all(),
        );
    }

    public static function waterPoint(WaterPoint $water, ?string $routeSlug = null): array
    {
        $osm = $water->source === 'osm';

        return [
            'id' => $water->id,
            'name' => self::text($water->title),
            'type' => $water->point_type ?: null,
            'notes' => self::text($water->notes),
            'lat' => (float) $water->latitude,
            'lng' => (float) $water->longitude,
            'route' => $routeSlug,
            'source' => $water->source ?: null,
            'osm' => $water->osm_type && $water->osm_id ? "{$water->osm_type}/{$water->osm_id}" : null,
            'updated_at' => OpenData::iso($water->updated_at),
            'osm_derived' => $osm,
            'licence' => OpenData::licence($osm),
        ];
    }

    public static function waterFeature(WaterPoint $water, ?string $routeSlug = null): array
    {
        $data = self::waterPoint($water, $routeSlug);

        return self::feature(['type' => 'Point', 'coordinates' => [$data['lng'], $data['lat']]],
            ['kind' => 'water', 'licence' => $data['licence']['geometry']['name']] + collect($data)->except(['lat', 'lng', 'licence'])->all());
    }

    public static function region(RouteRegion|RefugeRegion $region, string $locale, int $count): array
    {
        return [
            'id' => $region->id,
            'slug' => $region->slug,
            'name' => $region->tr('name', $locale),
            'parent_id' => $region->parent_id ?: null,
            'count' => $count,
        ];
    }

    public static function isOsmRoute(Route $route): bool
    {
        return ($route->meta['import']['source'] ?? null) === 'osm';
    }

    public static function feature(array $geometry, array $properties): array
    {
        return ['type' => 'Feature', 'geometry' => $geometry, 'properties' => $properties];
    }

    /** [minLng, minLat, maxLng, maxLat] of a list of features. */
    public static function bboxOf(array $features): ?array
    {
        $minX = $minY = INF;
        $maxX = $maxY = -INF;
        $visit = function ($coords) use (&$visit, &$minX, &$minY, &$maxX, &$maxY) {
            if (is_array($coords) && isset($coords[0]) && is_numeric($coords[0])) {
                [$x, $y] = $coords;
                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);

                return;
            }
            foreach ((array) $coords as $c) {
                $visit($c);
            }
        };
        foreach ($features as $f) {
            $visit($f['geometry']['coordinates'] ?? []);
        }

        return is_finite($minX) ? [round($minX, 6), round($minY, 6), round($maxX, 6), round($maxY, 6)] : null;
    }

    /** Plain text (HTML stripped, entities decoded), optionally trimmed to a word count. */
    public static function text(?string $value, ?int $words = null): ?string
    {
        if ($value === null) {
            return null;
        }
        $plain = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($plain === '') {
            return null;
        }

        return $words ? RoutePresenter::words($plain, $words) : $plain;
    }
}
