<?php

namespace App\Services\Weather;

use App\Models\Route;
use App\Support\Maps\TrackGeometry;
use Illuminate\Support\Facades\Cache;

/**
 * The two forecast points of a route: the start and the highest point.
 *
 * Start: routes.start_lat/lng (elevation from the first GPX point when known,
 * otherwise Open-Meteo's terrain model). Summit: the highest GPX track point;
 * without a GPX, the start coordinate corrected to routes.gpx_max_ele.
 * The summit is dropped when it is practically the start (flat or tiny routes).
 */
class RoutePoints
{
    /** A summit forecast is only worth showing this much higher, or this far away, from the start. */
    public const MIN_CLIMB_M = 150;

    public const MIN_DISTANCE_KM = 1.0;

    public const MOUNTAIN_M = 500;

    /** @return array{start: ?array{lat: float, lng: float, ele: ?int}, summit: ?array{lat: float, lng: float, ele: int}} */
    public static function for(Route $trail): array
    {
        $trail->loadMissing('gpx');
        $version = ($trail->gpx?->updated_at?->timestamp ?? 0).'-'.($trail->updated_at?->timestamp ?? 0);

        return Cache::remember("route-weather-points:v1:{$trail->id}:{$version}", now()->addDay(), fn () => self::resolve($trail));
    }

    /** @return array{start: ?array, summit: ?array} */
    public static function resolve(Route $trail): array
    {
        $lat = $trail->start_lat !== null ? (float) $trail->start_lat : null;
        $lng = $trail->start_lng !== null ? (float) $trail->start_lng : null;
        $track = ($xml = $trail->gpx?->contents()) ? TrackGeometry::startAndSummit($xml) : ['start' => null, 'summit' => null];

        $start = OpenMeteo::validCoordinates($lat, $lng)
            ? ['lat' => $lat, 'lng' => $lng, 'ele' => self::startElevation($lat, $lng, $track['start'])]
            : ($track['start'] && OpenMeteo::validCoordinates($track['start']['lat'], $track['start']['lng']) ? $track['start'] : null);

        $summit = $track['summit'];
        if (! $summit && $start && $trail->gpx_max_ele) {
            $summit = ['lat' => $start['lat'], 'lng' => $start['lng'], 'ele' => (int) $trail->gpx_max_ele];
        }
        if ($summit && $start && ! self::distinct($start, $summit)) {
            $summit = null;
        }

        return ['start' => $start, 'summit' => $summit];
    }

    /** The first GPX point's elevation, when that point really is the route start (within ~500 m). */
    private static function startElevation(float $lat, float $lng, ?array $trackStart): ?int
    {
        if (! $trackStart || $trackStart['ele'] === null) {
            return null;
        }

        return TrackGeometry::haversineKm($lat, $lng, $trackStart['lat'], $trackStart['lng']) <= 0.5 ? $trackStart['ele'] : null;
    }

    private static function distinct(array $start, array $summit): bool
    {
        if ($start['ele'] !== null) {
            return $summit['ele'] - $start['ele'] >= self::MIN_CLIMB_M;
        }

        // Start elevation unknown: a summit far from the start, or a mountain elevation, is worth its own forecast
        return TrackGeometry::haversineKm($start['lat'], $start['lng'], $summit['lat'], $summit['lng']) >= self::MIN_DISTANCE_KM
            || $summit['ele'] >= self::MOUNTAIN_M;
    }
}
