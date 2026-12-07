<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;
use SimpleXMLElement;

/**
 * GPX → route statistics (legacy GPX\Parser). Namespace-agnostic XPath,
 * elevation smoothed with a moving average (window 7), ascent/descent only
 * for diffs > 2 m, max grade over segments ≥ 20 m ignoring grades ≥ 80 %.
 */
final class GpxParser
{
    public const MAX_POINTS = 150000;

    public const LOOP_GAP_M = 250;

    /**
     * @return array<string, mixed>
     *
     * @throws TrailIntelligenceException
     */
    public function parse(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = trim($xml) === '' ? false : simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $doc) {
            throw new TrailIntelligenceException('Το αρχείο δεν είναι έγκυρο GPX.', 400);
        }

        $waypoints = [];
        foreach ((array) $doc->xpath('//*[local-name()="wpt"]') as $wpt) {
            $a = $wpt->attributes();
            $lat = isset($a['lat']) ? (float) $a['lat'] : 0;
            $lon = isset($a['lon']) ? (float) $a['lon'] : 0;
            $nameNode = $wpt->xpath('./*[local-name()="name"]');
            $typeNode = $wpt->xpath('./*[local-name()="type" or local-name()="sym"]');
            $name = ! empty($nameNode) ? trim((string) $nameNode[0]) : '';
            $type = ! empty($typeNode) ? trim((string) $typeNode[0]) : 'waypoint';
            if ($lat && $lon && $name !== '') {
                $waypoints[] = ['name' => $name, 'type' => $type, 'lat' => $lat, 'lon' => $lon];
            }
        }

        $nodes = $doc->xpath('//*[local-name()="trkpt"]');
        if (! $nodes) {
            $nodes = $doc->xpath('//*[local-name()="rtept"]');
        }
        $points = [];
        foreach ((array) $nodes as $pt) {
            $a = $pt->attributes();
            $lat = isset($a['lat']) ? (float) $a['lat'] : 0;
            $lon = isset($a['lon']) ? (float) $a['lon'] : 0;
            $e = $pt->xpath('./*[local-name()="ele"]');
            $ele = ! empty($e) && trim((string) $e[0]) !== '' ? (float) $e[0] : null;
            if ($lat && $lon) {
                $points[] = ['lat' => $lat, 'lon' => $lon, 'ele' => $ele];
            }
        }

        $count = count($points);
        if ($count < 2) {
            throw new TrailIntelligenceException('Το GPX δεν έχει αρκετά σημεία.', 400);
        }
        if ($count > self::MAX_POINTS) {
            throw new TrailIntelligenceException('Το GPX περιέχει υπερβολικά πολλά σημεία.', 400);
        }

        $smoothed = $this->smooth($points, 7);
        $distance = 0.0;
        $ascent = 0.0;
        $descent = 0.0;
        $maxGrade = 0.0;
        for ($i = 1; $i < $count; $i++) {
            $segment = Geo::between($points[$i - 1], $points[$i]);
            $distance += $segment;
            if ($smoothed[$i - 1] !== null && $smoothed[$i] !== null) {
                $d = $smoothed[$i] - $smoothed[$i - 1];
                if ($d > 2) {
                    $ascent += $d;
                } elseif ($d < -2) {
                    $descent += abs($d);
                }
                if ($segment >= 20) {
                    $grade = abs($d) / $segment * 100;
                    if ($grade > $maxGrade && $grade < 80) {
                        $maxGrade = $grade;
                    }
                }
            }
        }

        $elev = array_values(array_filter(array_column($points, 'ele'), fn ($e) => $e !== null));
        $first = $points[0];
        $last = $points[$count - 1];
        $gap = Geo::between($first, $last);

        return [
            'point_count' => $count,
            'distance_km' => round($distance / 1000, 2),
            'ascent_m' => (int) round($ascent),
            'descent_m' => (int) round($descent),
            'min_elevation_m' => $elev ? (int) round(min($elev)) : null,
            'max_elevation_m' => $elev ? (int) round(max($elev)) : null,
            'start' => ['lat' => $first['lat'], 'lon' => $first['lon']],
            'middle' => $this->point($points[(int) floor(($count - 1) / 2)]),
            'end' => ['lat' => $last['lat'], 'lon' => $last['lon']],
            'high_point' => $this->extremePoint($points, true),
            'low_point' => $this->extremePoint($points, false),
            'centroid' => $this->centroid($points),
            'bounds' => $this->bounds($points),
            'start_end_distance_m' => (int) round($gap),
            'is_loop' => $gap <= self::LOOP_GAP_M,
            'max_grade_percent' => round($maxGrade, 1),
            'sample_points' => $this->sample($points, 10),
            'route_points' => $this->routeSample($points, 80),
            'gpx_waypoints' => $waypoints,
        ];
    }

    private function point(array $p): array
    {
        return ['lat' => (float) $p['lat'], 'lon' => (float) $p['lon'], 'ele' => $p['ele'] === null ? null : (float) $p['ele']];
    }

    private function extremePoint(array $points, bool $high): array
    {
        $best = null;
        foreach ($points as $p) {
            if ($p['ele'] === null) {
                continue;
            }
            if ($best === null || ($high ? $p['ele'] > $best['ele'] : $p['ele'] < $best['ele'])) {
                $best = $p;
            }
        }

        return $best ? $this->point($best) : [];
    }

    private function centroid(array $points): array
    {
        $n = count($points);

        return ['lat' => array_sum(array_column($points, 'lat')) / $n, 'lon' => array_sum(array_column($points, 'lon')) / $n];
    }

    private function bounds(array $points): array
    {
        $lats = array_column($points, 'lat');
        $lons = array_column($points, 'lon');

        return ['south' => min($lats), 'west' => min($lons), 'north' => max($lats), 'east' => max($lons)];
    }

    /**
     * @return array<int, float|null>
     */
    private function smooth(array $points, int $window): array
    {
        $out = [];
        $n = count($points);
        $h = intdiv($window, 2);
        for ($i = 0; $i < $n; $i++) {
            if ($points[$i]['ele'] === null) {
                $out[] = null;

                continue;
            }
            $sum = 0.0;
            $valid = 0;
            for ($j = max(0, $i - $h); $j <= min($n - 1, $i + $h); $j++) {
                if ($points[$j]['ele'] !== null) {
                    $sum += $points[$j]['ele'];
                    $valid++;
                }
            }
            $out[] = $valid ? $sum / $valid : $points[$i]['ele'];
        }

        return $out;
    }

    private function routeSample(array $points, int $max): array
    {
        $n = count($points);
        $cum = [0.0];
        $total = 0.0;
        for ($i = 1; $i < $n; $i++) {
            $total += Geo::between($points[$i - 1], $points[$i]);
            $cum[$i] = $total;
        }
        $count = min($max, $n);
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $idx = $count === 1 ? 0 : (int) round($i * ($n - 1) / ($count - 1));
            $out[] = [
                'lat' => (float) $points[$idx]['lat'],
                'lon' => (float) $points[$idx]['lon'],
                'ele' => $points[$idx]['ele'] === null ? null : (float) $points[$idx]['ele'],
                'distance_km' => round($cum[$idx] / 1000, 3),
                'progress_percent' => $total > 0 ? round($cum[$idx] / $total * 100, 1) : 0,
            ];
        }

        return $out;
    }

    private function sample(array $points, int $max): array
    {
        $n = count($points);
        if ($n <= $max) {
            return $points;
        }
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $idx = (int) round($i * ($n - 1) / ($max - 1));
            $out[] = ['lat' => $points[$idx]['lat'], 'lon' => $points[$idx]['lon']];
        }

        return $out;
    }
}
