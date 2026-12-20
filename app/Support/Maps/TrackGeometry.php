<?php

namespace App\Support\Maps;

use XMLReader;

/** GPX → simplified [lng, lat] line segments for web maps. */
class TrackGeometry
{
    /** @return list<list<array{0: float, 1: float}>> one list per track segment (or route) */
    public static function fromGpx(string $xml, float $tolerance = 0.00004): array
    {
        if (str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            return [];
        }

        $segments = [];
        $current = [];
        $reader = new XMLReader;
        if (! @$reader->XML($xml, null, LIBXML_NONET)) {
            return [];
        }
        while (@$reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && in_array($reader->localName, ['trkpt', 'rtept'], true)) {
                $lat = (float) $reader->getAttribute('lat');
                $lon = (float) $reader->getAttribute('lon');
                if (abs($lat) <= 90 && abs($lon) <= 180 && ($lat !== 0.0 || $lon !== 0.0)) {
                    $current[] = [round($lon, 6), round($lat, 6)];
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && in_array($reader->localName, ['trkseg', 'rte'], true)) {
                if (count($current) > 1) {
                    $segments[] = self::simplify($current, $tolerance);
                }
                $current = [];
            }
        }
        $reader->close();
        if (count($current) > 1) {
            $segments[] = self::simplify($current, $tolerance);
        }

        return $segments;
    }

    /**
     * Named waypoints (<wpt> with a <name>), in file order.
     *
     * @return list<array{0: float, 1: float, 2: string}> [lat, lng, name]
     */
    public static function waypoints(string $xml, int $max = 200): array
    {
        if (str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            return [];
        }
        $out = [];
        $reader = new XMLReader;
        if (! @$reader->XML($xml, null, LIBXML_NONET)) {
            return [];
        }
        $lat = $lon = null;
        $depth = -1;
        while (@$reader->read() && count($out) < $max) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'wpt') {
                $lat = (float) $reader->getAttribute('lat');
                $lon = (float) $reader->getAttribute('lon');
                $depth = $reader->depth;
                if (abs($lat) > 90 || abs($lon) > 180 || ($lat === 0.0 && $lon === 0.0)) {
                    $lat = $lon = null;
                }
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'name' && $lat !== null && $reader->depth === $depth + 1) {
                $name = trim(preg_replace('/\s+/u', ' ', $reader->readString()));
                if ($name !== '') {
                    $out[] = [round($lat, 6), round($lon, 6), mb_substr($name, 0, 80)];
                }
                $lat = $lon = null;
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'wpt') {
                $lat = $lon = null;
            }
        }
        $reader->close();

        return $out;
    }

    /**
     * Elevation profile: [distance_km, elevation_m, lng, lat] sampled evenly by
     * distance (at most $samples points). Empty when the GPX has no <ele>.
     *
     * @return list<array{0: float, 1: int, 2: float, 3: float}>
     */
    public static function profile(string $xml, int $samples = 400): array
    {
        if (str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            return [];
        }
        $points = [];
        $reader = new XMLReader;
        if (! @$reader->XML($xml, null, LIBXML_NONET)) {
            return [];
        }
        $lat = $lon = null;
        while (@$reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if (in_array($reader->localName, ['trkpt', 'rtept'], true)) {
                $lat = (float) $reader->getAttribute('lat');
                $lon = (float) $reader->getAttribute('lon');
            } elseif ($reader->localName === 'ele' && $lat !== null) {
                $ele = (float) $reader->readString();
                if ($ele > -500 && $ele < 9000) {
                    $points[] = [$lon, $lat, $ele];
                }
                $lat = $lon = null;
            }
        }
        $reader->close();
        if (count($points) < 2) {
            return [];
        }

        // Cumulative distance, then one sample per distance bin
        $distance = 0.0;
        $withDistance = [[0.0, $points[0]]];
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $distance += self::haversineKm($points[$i - 1][1], $points[$i - 1][0], $points[$i][1], $points[$i][0]);
            $withDistance[] = [$distance, $points[$i]];
        }
        $step = $distance / max(1, $samples - 1);
        $profile = [];
        $next = 0.0;
        foreach ($withDistance as [$d, [$lng, $lat, $ele]]) {
            if ($d + 1e-9 >= $next) {
                $profile[] = [round($d, 3), (int) round($ele), round($lng, 6), round($lat, 6)];
                $next = $d + $step;
            }
        }
        [$d, [$lng, $lat, $ele]] = end($withDistance);
        if (end($profile)[0] !== round($d, 3)) {
            $profile[] = [round($d, 3), (int) round($ele), round($lng, 6), round($lat, 6)];
        }

        return $profile;
    }

    /**
     * First track point and the highest point (by <ele>) of a GPX.
     * The start has a null elevation when the GPX carries none; summit is null then.
     *
     * @return array{start: ?array{lat: float, lng: float, ele: ?int}, summit: ?array{lat: float, lng: float, ele: int}}
     */
    public static function startAndSummit(string $xml): array
    {
        $result = ['start' => null, 'summit' => null];
        if (str_contains($xml, "\0") || preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            return $result;
        }
        $reader = new XMLReader;
        if (! @$reader->XML($xml, null, LIBXML_NONET)) {
            return $result;
        }
        $lat = $lon = null;
        while (@$reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if (in_array($reader->localName, ['trkpt', 'rtept'], true)) {
                $lat = (float) $reader->getAttribute('lat');
                $lon = (float) $reader->getAttribute('lon');
                if (abs($lat) > 90 || abs($lon) > 180 || ($lat === 0.0 && $lon === 0.0)) {
                    $lat = $lon = null;

                    continue;
                }
                $result['start'] ??= ['lat' => round($lat, 6), 'lng' => round($lon, 6), 'ele' => null];
            } elseif ($reader->localName === 'ele' && $lat !== null) {
                $ele = (float) $reader->readString();
                if ($ele > -500 && $ele < 9000) {
                    if ($result['start']['lat'] === round($lat, 6) && $result['start']['lng'] === round($lon, 6) && $result['start']['ele'] === null) {
                        $result['start']['ele'] = (int) round($ele);
                    }
                    if ($result['summit'] === null || $ele > $result['summit']['ele']) {
                        $result['summit'] = ['lat' => round($lat, 6), 'lng' => round($lon, 6), 'ele' => (int) round($ele)];
                    }
                }
                $lat = $lon = null;
            }
        }
        $reader->close();

        return $result;
    }

    public static function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** Douglas–Peucker (iterative), tolerance in degrees (~4 m at 0.00004). */
    public static function simplify(array $points, float $tolerance): array
    {
        $n = count($points);
        if ($n < 3) {
            return $points;
        }
        $keep = array_fill(0, $n, false);
        $keep[0] = $keep[$n - 1] = true;
        $stack = [[0, $n - 1]];
        while ($stack) {
            [$first, $last] = array_pop($stack);
            $maxDistance = 0.0;
            $index = 0;
            for ($i = $first + 1; $i < $last; $i++) {
                $d = self::perpendicular($points[$i], $points[$first], $points[$last]);
                if ($d > $maxDistance) {
                    $maxDistance = $d;
                    $index = $i;
                }
            }
            if ($maxDistance > $tolerance) {
                $keep[$index] = true;
                $stack[] = [$first, $index];
                $stack[] = [$index, $last];
            }
        }

        return array_values(array_filter($points, fn ($p, $i) => $keep[$i], ARRAY_FILTER_USE_BOTH));
    }

    private static function perpendicular(array $p, array $a, array $b): float
    {
        [$x, $y] = $p;
        [$x1, $y1] = $a;
        [$x2, $y2] = $b;
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        if ($dx === 0.0 && $dy === 0.0) {
            return hypot($x - $x1, $y - $y1);
        }

        return abs($dy * $x - $dx * $y + $x2 * $y1 - $y2 * $x1) / hypot($dx, $dy);
    }
}
