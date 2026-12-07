<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;

/**
 * Scores OSM POIs by type weight and distance to the track; separates
 * top / title / passage candidates from ignored ones.
 */
final class PoiIntelligence
{
    public const WEIGHTS = [
        'city' => 100, 'town' => 97, 'village' => 93, 'gorge' => 98, 'canyon' => 98, 'peak' => 96,
        'lake' => 94, 'waterfall' => 92, 'national_park' => 90, 'forest' => 84, 'hamlet' => 82,
        'castle' => 82, 'archaeological_site' => 80, 'alpine_hut' => 78, 'wilderness_hut' => 76,
        'river' => 75, 'saddle' => 72, 'viewpoint' => 70, 'spring' => 66, 'monastery' => 64,
        'locality' => 56, 'bridge' => 52, 'ruins' => 48, 'information' => 35, 'drinking_water' => 34,
        'shelter' => 32, 'cave_entrance' => 68, 'church' => 16, 'place_of_worship' => 14,
        'wayside_shrine' => 10, 'bench' => 2,
    ];

    public const DEFAULT_WEIGHT = 40;

    private const LOW_VALUE = ['church', 'place_of_worship', 'wayside_shrine', 'bench'];

    private const NOT_TITLE = ['church', 'place_of_worship', 'wayside_shrine', 'drinking_water', 'information', 'shelter', 'bridge', 'ruins'];

    private const SETTLEMENTS = ['city', 'town', 'village', 'hamlet', 'locality'];

    /**
     * @return array{total_detected: int, classified_count: int, top_pois: array, title_candidates: array, passage_places: array, ignored: array, ranked: array, confidence: int}
     */
    public function analyze(array $pois, array $stats, array $geo = []): array
    {
        $samples = array_values(array_filter((array) ($stats['sample_points'] ?? []), fn ($p) => isset($p['lat'], $p['lon'])));
        if (! empty($stats['start'])) {
            array_unshift($samples, $stats['start']);
        }
        if (! empty($stats['end'])) {
            $samples[] = $stats['end'];
        }
        $start = (array) ($stats['start'] ?? []);
        $end = (array) ($stats['end'] ?? []);
        $startName = (string) ($geo['route_context']['authoritative_start'] ?? $geo['start_locality'] ?? '');
        $endName = (string) ($geo['route_context']['authoritative_end'] ?? $geo['end_locality'] ?? '');

        $ranked = [];
        $ignored = [];
        foreach ($pois as $poi) {
            if (! is_array($poi)) {
                continue;
            }
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($poi['name'] ?? '')));
            $lat = $poi['lat'] ?? null;
            $lon = $poi['lon'] ?? null;
            if ($name === '' || ! is_numeric($lat) || ! is_numeric($lon)) {
                continue;
            }
            $type = self::normalizeType($poi);
            $base = self::weight($type);
            $routeDistance = $this->nearestDistance((float) $lat, (float) $lon, $samples);
            $startDistance = Geo::between(['lat' => $lat, 'lon' => $lon], $start);
            $endDistance = Geo::between(['lat' => $lat, 'lon' => $lon], $end);
            $score = self::score($base, $routeDistance, $name);
            $confidence = max(1, min(99, (int) round(35 + $base * 0.45 - max(0, $routeDistance - 100) / 25)));

            $item = [
                'name' => $name, 'type' => $type, 'lat' => (float) $lat, 'lon' => (float) $lon,
                'score' => max(0, $score), 'confidence' => $confidence,
                'distance_to_route_m' => (int) round($routeDistance),
                'distance_to_start_m' => (int) round($startDistance),
                'distance_to_end_m' => (int) round($endDistance),
                'title_eligible' => self::titleEligible($type, $base, $score),
                'passage_eligible' => $this->passageEligible($type, $routeDistance, $startDistance, $endDistance, $name, $startName, $endName),
            ];
            if ($item['score'] < 35 || $routeDistance > 900 || in_array($type, self::LOW_VALUE, true)) {
                $item['ignored_reason'] = $this->ignoredReason($type, $routeDistance, $score);
                $ignored[] = $item;
            } else {
                $ranked[] = $item;
            }
        }

        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score'] ?: $a['distance_to_route_m'] <=> $b['distance_to_route_m']);
        usort($ignored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $ranked = $this->unique($ranked, 12);
        $ignored = $this->unique($ignored, 12);
        $top = array_slice(array_values(array_filter($ranked, fn ($x) => $x['score'] >= 55)), 0, 6);
        $titleCandidates = array_slice(array_values(array_filter($ranked, fn ($x) => ! empty($x['title_eligible']))), 0, 5);
        $passages = array_slice(array_values(array_filter($ranked, fn ($x) => ! empty($x['passage_eligible']))), 0, 4);

        return [
            'total_detected' => count($pois),
            'classified_count' => count($ranked) + count($ignored),
            'top_pois' => $top,
            'title_candidates' => $titleCandidates,
            'passage_places' => $passages,
            'ignored' => $ignored,
            'ranked' => $ranked,
            'confidence' => $this->confidence($ranked, $top, $samples),
        ];
    }

    /** weight − min(38, dist/35), +8 if ≤ 120 m, +4 if ≤ 300 m; administrative names score 0. */
    public static function score(int $base, float $routeDistance, string $name): int
    {
        $score = $base - min(38, (int) round($routeDistance / 35));
        if ($routeDistance <= 120) {
            $score += 8;
        } elseif ($routeDistance <= 300) {
            $score += 4;
        }

        return self::isAdministrative($name) ? 0 : $score;
    }

    public static function normalizeType(array $poi): string
    {
        $tags = (array) ($poi['tags'] ?? []);
        $raw = strtolower((string) ($poi['type'] ?? $poi['category'] ?? ''));
        if (($tags['amenity'] ?? '') === 'place_of_worship') {
            return 'place_of_worship';
        }
        if (str_contains($raw, 'church') || str_contains($raw, 'chapel')) {
            return 'church';
        }
        foreach (array_keys(self::WEIGHTS) as $type) {
            if (str_contains($raw, $type)) {
                return $type;
            }
        }

        return preg_replace('/[^a-z0-9_]+/', '_', $raw) ?: 'other';
    }

    public static function weight(string $type): int
    {
        return self::WEIGHTS[$type] ?? self::DEFAULT_WEIGHT;
    }

    public static function titleEligible(string $type, int $base, int $score): bool
    {
        return ! in_array($type, self::NOT_TITLE, true) && $base >= 64 && $score >= 55;
    }

    private function passageEligible(string $type, float $route, float $start, float $end, string $name, string $startName, string $endName): bool
    {
        if (! in_array($type, self::SETTLEMENTS, true) || $route > 650) {
            return false;
        }
        if ($start < 900 || $end < 900) {
            return false;
        }

        return ! Geo::same($name, $startName) && ! Geo::same($name, $endName);
    }

    private function ignoredReason(string $type, float $distance, int $score): string
    {
        if (in_array($type, self::LOW_VALUE, true)) {
            return 'Χαμηλή σημασία για τίτλο και κύρια αφήγηση';
        }
        if ($distance > 900) {
            return 'Πολύ μακριά από τη χάραξη';
        }
        if ($score < 35) {
            return 'Χαμηλό relevance score';
        }

        return 'Δεν πέρασε το όριο αξιοπιστίας';
    }

    private function nearestDistance(float $lat, float $lon, array $points): float
    {
        $nearest = Geo::nearest($lat, $lon, $points);

        return $nearest ? $nearest['distance_m'] : 999999;
    }

    private function unique(array $items, int $limit): array
    {
        $seen = [];
        $out = [];
        foreach ($items as $x) {
            $k = mb_strtolower($x['name'].'|'.$x['type']);
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $x;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private function confidence(array $ranked, array $top, array $samples): int
    {
        if (! $ranked) {
            return 20;
        }
        $score = 45 + min(25, count($ranked) * 3) + min(20, count($top) * 5);
        if (count($samples) >= 8) {
            $score += 8;
        }

        return min(98, $score);
    }

    private static function isAdministrative(string $v): bool
    {
        return (bool) preg_match('/\b(Δήμος|Δημοτική\s+Ενότητα|Περιφερειακή\s+Ενότητα|Περιφέρεια|Municipality|Regional Unit)\b/ui', $v);
    }
}
