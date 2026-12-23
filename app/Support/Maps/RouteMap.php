<?php

namespace App\Support\Maps;

use App\Models\Route;
use App\Models\RouteStage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Route map data (route page map.json and the app API): GeoJSON features for the
 * GPX track, start/finish, water points and peaks, plus the elevation profile
 * ([km, elevation, lng, lat] rows). Cached per route/GPX version and locale.
 */
final class RouteMap
{
    /** @return array{features: list<array>, profile: list<array>} */
    public static function data(Route $trail): array
    {
        $trail->loadMissing('gpx');
        $version = optional($trail->gpx)->updated_at?->timestamp.'-'.$trail->updated_at?->timestamp;

        return Cache::remember("route-map:v2:{$trail->id}:{$version}:".app()->getLocale(), now()->addDay(), function () use ($trail) {
            $xml = $trail->gpx?->contents();

            return ['features' => self::features($trail), 'profile' => $xml ? TrackGeometry::profile($xml) : []];
        });
    }

    public static function features(Route $trail): array
    {
        $segments = ($xml = $trail->gpx?->contents()) ? TrackGeometry::fromGpx($xml) : [];
        $features = $segments ? self::track($segments, $trail->tr('start_point'), $trail->tr('end_point')) : [];

        if (! $segments && $trail->start_lat !== null && $trail->start_lng !== null) {
            $features[] = self::point([(float) $trail->start_lng, (float) $trail->start_lat], 'start', __('maps.start'), $trail->tr('start_point'));
        }

        foreach ($trail->waterPoints()->where('status', 'published')->whereNotNull('latitude')->get() as $water) {
            $features[] = self::point([(float) $water->longitude, (float) $water->latitude], 'water', $water->title, $water->notes, label: false);
        }

        // Peaks and other OSM points along the route (table added by the OSM pipeline)
        if (Schema::hasTable('route_pois')) {
            $nameColumn = app()->getLocale() === 'en' ? 'name_en' : 'name';
            foreach (DB::table('route_pois')->where('route_id', $trail->id)->whereNotNull('lat')->orderBy('distance_along_m')->get() as $poi) {
                $name = $poi->{$nameColumn} ?: $poi->name;
                $title = trim($name.($poi->ele ? ' · '.$poi->ele.' m' : ''));
                if ($title !== '') {
                    $features[] = self::point([(float) $poi->lng, (float) $poi->lat], 'poi', $title, null, label: $poi->type === 'peak');
                }
            }
        }

        return $features;
    }

    /**
     * One stage: its track and start/finish on top of the whole route ("context", drawn faintly).
     *
     * @return array{features: list<array>, profile: list<array>}
     */
    public static function stage(Route $trail, RouteStage $stage, string $xml): array
    {
        $segments = TrackGeometry::fromGpx($xml);
        if (! $segments) {
            return ['features' => [], 'profile' => []];
        }
        $features = self::track($segments, $stage->tr('start'), $stage->tr('finish'));
        if (($full = $trail->gpx?->contents()) && ($route = TrackGeometry::fromGpx($full))) {
            array_unshift($features, self::line($route, 'context'));
        }

        return ['features' => $features, 'profile' => TrackGeometry::profile($xml)];
    }

    /** Track line plus start/finish points (no finish on loops). */
    private static function track(array $segments, ?string $startText, ?string $endText): array
    {
        $first = $segments[0][0];
        $lastSegment = $segments[array_key_last($segments)];
        $last = $lastSegment[array_key_last($lastSegment)];

        $features = [self::line($segments, 'track'), self::point($first, 'start', __('maps.start'), $startText)];
        if (hypot($last[0] - $first[0], $last[1] - $first[1]) > 0.0004) {
            $features[] = self::point($last, 'end', __('maps.end'), $endText);
        }

        return $features;
    }

    private static function line(array $segments, string $kind): array
    {
        return self::feature(count($segments) === 1
            ? ['type' => 'LineString', 'coordinates' => $segments[0]]
            : ['type' => 'MultiLineString', 'coordinates' => $segments], ['kind' => $kind]);
    }

    private static function point(array $coordinates, string $kind, string $title, ?string $text = null, bool $label = true): array
    {
        $popup = '<strong>'.e($title).'</strong>'.($text ? e(Str::limit(strip_tags($text), 140)) : '');

        return self::feature(['type' => 'Point', 'coordinates' => $coordinates], array_filter([
            'kind' => $kind,
            'label' => $label && $kind === 'poi' ? $title : null,
            'popup' => $popup,
        ]));
    }

    private static function feature(array $geometry, array $properties): array
    {
        return ['type' => 'Feature', 'geometry' => $geometry, 'properties' => $properties];
    }
}
