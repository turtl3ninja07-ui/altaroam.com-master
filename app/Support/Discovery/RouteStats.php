<?php

namespace App\Support\Discovery;

use App\Models\Route;
use App\Support\Dashboard\GpxParser;
use Illuminate\Support\Facades\Cache;

/**
 * Distance / ascent / max elevation of a route for planning: measured from
 * its GPX file (cached per file version), falling back to the stored stats.
 */
final class RouteStats
{
    /** @return array{distance_km: ?float, ascent_m: ?int, max_ele: ?int, from_gpx: bool} */
    public static function for(Route $route): array
    {
        $route->loadMissing('gpx');
        $gpx = $route->gpx;
        $measured = null;
        if ($gpx) {
            $key = "route-stats:v1:{$gpx->id}:".($gpx->updated_at?->timestamp ?? 0);
            $measured = Cache::remember($key, now()->addWeek(), function () use ($gpx) {
                $xml = $gpx->contents();
                $parsed = $xml ? GpxParser::parse($xml, trusted: true) : null;

                return $parsed ? [
                    'distance_km' => round((float) $parsed['distance_km'], 2),
                    'ascent_m' => (int) $parsed['ascent'],
                    'max_ele' => $parsed['max_ele'],
                ] : false;
            }) ?: null;
        }

        return [
            'distance_km' => $measured['distance_km'] ?? ($route->distance_km !== null ? round((float) $route->distance_km, 2) : null),
            'ascent_m' => $measured['ascent_m'] ?? ($route->ascent_m !== null ? (int) $route->ascent_m : null),
            'max_ele' => $measured['max_ele'] ?? $route->gpx_max_ele ?? $route->max_altitude_m,
            'from_gpx' => $measured !== null,
        ];
    }
}
