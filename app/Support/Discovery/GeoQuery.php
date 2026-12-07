<?php

namespace App\Support\Discovery;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * "Within N km of a point" for Eloquent/query builders: a bounding-box
 * prefilter (uses the geo_* lat/lng indexes) and the haversine distance in
 * SQL, selected as `away_km` and used for the radius check and ordering.
 */
final class GeoQuery
{
    public const EARTH_KM = 6371.0088;

    /** @return array{0: float, 1: float, 2: float, 3: float} min lat, max lat, min lng, max lng */
    public static function bbox(float $lat, float $lng, float $km): array
    {
        $dLat = $km / 111.195;
        $dLng = $km / (111.195 * max(0.01, cos(deg2rad($lat))));

        return [$lat - $dLat, $lat + $dLat, $lng - $dLng, $lng + $dLng];
    }

    /** SQL haversine expression (km) and its bindings. */
    public static function distanceSql(string $latColumn, string $lngColumn, float $lat, float $lng): array
    {
        $sql = sprintf(
            '(%1$F * 2 * ASIN(SQRT(LEAST(1, POWER(SIN(RADIANS(%2$s - ?) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS(%2$s)) * POWER(SIN(RADIANS(%3$s - ?) / 2), 2)))))',
            self::EARTH_KM, $latColumn, $lngColumn,
        );

        return [$sql, [$lat, $lat, $lng]];
    }

    /**
     * Adds the bbox prefilter, `away_km` select, the radius check and nearest-first ordering.
     */
    public static function within(EloquentBuilder|QueryBuilder $query, string $latColumn, string $lngColumn, float $lat, float $lng, float $km): EloquentBuilder|QueryBuilder
    {
        [$minLat, $maxLat, $minLng, $maxLng] = self::bbox($lat, $lng, $km);
        [$sql, $bindings] = self::distanceSql($latColumn, $lngColumn, $lat, $lng);

        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        if ($base->columns === null) {
            $query->select($base->from.'.*');
        }

        return $query
            ->whereNotNull($latColumn)->whereNotNull($lngColumn)
            ->whereBetween($latColumn, [$minLat, $maxLat])
            ->whereBetween($lngColumn, [$minLng, $maxLng])
            ->selectRaw("{$sql} as away_km", $bindings)
            ->whereRaw("{$sql} <= ?", [...$bindings, $km])
            ->orderBy('away_km');
    }

    /** Great-circle distance in km (PHP side). */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Valid WGS84 coordinates (not 0,0). */
    public static function valid(mixed $lat, mixed $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng)
            && abs((float) $lat) <= 90 && abs((float) $lng) <= 180
            && ! ((float) $lat === 0.0 && (float) $lng === 0.0);
    }
}
