<?php

namespace App\Services\Osm;

/**
 * Small pure-PHP geometry helpers. Points are [lat, lng] pairs in degrees,
 * distances in metres (spherical earth; local equirectangular projection for
 * point-to-segment work, which is accurate to well under 1 % at hiking scales).
 */
final class Geo
{
    public const EARTH_RADIUS = 6371008.8;

    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** @param  list<array{0: float, 1: float}>  $points */
    public static function length(array $points): float
    {
        $m = 0.0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $m += self::distance($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1]);
        }

        return $m;
    }

    /**
     * Distance from P to segment AB and the position t ∈ [0, 1] of the closest point on AB.
     *
     * @return array{0: float, 1: float}
     */
    public static function pointToSegment(float $pLat, float $pLng, float $aLat, float $aLng, float $bLat, float $bLng): array
    {
        $kx = cos(deg2rad($pLat)) * M_PI / 180 * self::EARTH_RADIUS; // metres per degree of longitude here
        $ky = M_PI / 180 * self::EARTH_RADIUS;
        $ax = ($aLng - $pLng) * $kx;
        $ay = ($aLat - $pLat) * $ky;
        $bx = ($bLng - $pLng) * $kx;
        $by = ($bLat - $pLat) * $ky;
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $len2 = $dx * $dx + $dy * $dy;
        $t = $len2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2)) : 0.0;
        $cx = $ax + $t * $dx;
        $cy = $ay + $t * $dy;

        return [sqrt($cx * $cx + $cy * $cy), $t];
    }

    /**
     * Douglas–Peucker simplification (iterative), tolerance in metres. Keeps both ends.
     *
     * @param  list<array>  $points  [lat, lng, …]
     * @return list<array>
     */
    public static function simplify(array $points, float $tolerance): array
    {
        $n = count($points);
        if ($n < 3 || $tolerance <= 0) {
            return array_values($points);
        }
        $keep = array_fill(0, $n, false);
        $keep[0] = $keep[$n - 1] = true;
        $stack = [[0, $n - 1]];
        while ($stack) {
            [$first, $last] = array_pop($stack);
            $max = 0.0;
            $index = -1;
            for ($i = $first + 1; $i < $last; $i++) {
                [$d] = self::pointToSegment($points[$i][0], $points[$i][1], $points[$first][0], $points[$first][1], $points[$last][0], $points[$last][1]);
                if ($d > $max) {
                    $max = $d;
                    $index = $i;
                }
            }
            if ($index !== -1 && $max > $tolerance) {
                $keep[$index] = true;
                $stack[] = [$first, $index];
                $stack[] = [$index, $last];
            }
        }
        $out = [];
        foreach ($points as $i => $p) {
            if ($keep[$i]) {
                $out[] = $p;
            }
        }

        return $out;
    }

    /**
     * Bounding box [south, west, north, east], optionally padded by metres.
     *
     * @param  list<array>  $points
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    public static function bbox(array $points, float $padding = 0): ?array
    {
        if (! $points) {
            return null;
        }
        $lats = array_column($points, 0);
        $lngs = array_column($points, 1);
        [$s, $n, $w, $e] = [min($lats), max($lats), min($lngs), max($lngs)];
        if ($padding > 0) {
            $dLat = $padding / (M_PI / 180 * self::EARTH_RADIUS);
            $dLng = $padding / (M_PI / 180 * self::EARTH_RADIUS * max(0.01, cos(deg2rad(($s + $n) / 2))));
            [$s, $n, $w, $e] = [$s - $dLat, $n + $dLat, $w - $dLng, $e + $dLng];
        }

        return [$s, $w, $n, $e];
    }

    /** @param  array{0: float, 1: float, 2: float, 3: float}  $a  [s, w, n, e] */
    public static function bboxIntersects(array $a, array $b): bool
    {
        return $a[0] <= $b[2] && $a[2] >= $b[0] && $a[1] <= $b[3] && $a[3] >= $b[1];
    }

    public static function bboxContains(array $box, float $lat, float $lng): bool
    {
        return $lat >= $box[0] && $lat <= $box[2] && $lng >= $box[1] && $lng <= $box[3];
    }

    /**
     * Even-odd point-in-polygon over a set of polylines that together form closed
     * rings (outer and inner rings, in any order or split into pieces).
     *
     * @param  list<list<array{0: float, 1: float}>>  $rings
     */
    public static function pointInRings(float $lat, float $lng, array $rings): bool
    {
        $inside = false;
        foreach ($rings as $ring) {
            for ($i = 0, $n = count($ring), $j = $n - 1; $i < $n; $j = $i++) {
                if ($j === $n - 1 && ! self::closed($ring)) {
                    // open piece of a ring: no implicit closing edge (the next piece continues it)
                    continue;
                }
                [$yi, $xi] = $ring[$i];
                [$yj, $xj] = $ring[$j];
                if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi) {
                    $inside = ! $inside;
                }
            }
        }

        return $inside;
    }

    private static function closed(array $ring): bool
    {
        $first = $ring[0] ?? null;
        $last = $ring[count($ring) - 1] ?? null;

        return $first && $last && abs($first[0] - $last[0]) < 1e-9 && abs($first[1] - $last[1]) < 1e-9;
    }
}
