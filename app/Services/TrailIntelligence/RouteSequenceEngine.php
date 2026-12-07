<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;

/**
 * Orders ranked OSM POIs (≤ 700 m from the track) and GPX waypoints (≤ 900 m)
 * along the route by km / progress %, picks start (≤ 6 %) and finish (≥ 94 %)
 * landmarks and up to 5 narrative passages (5–95 %).
 */
final class RouteSequenceEngine
{
    private const ENDPOINT_TYPES = ['trailhead', 'city', 'town', 'village', 'hamlet', 'locality', 'alpine_hut', 'wilderness_hut', 'peak', 'saddle'];

    public function __construct(private readonly LandmarkRankingEngine $ranker = new LandmarkRankingEngine) {}

    /**
     * @return array<string, mixed>
     */
    public function build(array $stats, array $poiIntel, array $geo = []): array
    {
        $track = (array) ($stats['route_points'] ?? $stats['sample_points'] ?? []);
        $distance = (float) ($stats['distance_km'] ?? 0);
        $candidates = [];

        foreach ((array) ($poiIntel['ranked'] ?? []) as $poi) {
            if (empty($poi['name']) || empty($poi['type']) || ! is_numeric($poi['lat'] ?? null) || ! is_numeric($poi['lon'] ?? null)) {
                continue;
            }
            $nearest = Geo::nearest((float) $poi['lat'], (float) $poi['lon'], $track);
            if (! $nearest || $nearest['distance_m'] > 700) {
                continue;
            }
            $score = (int) ($poi['score'] ?? 0) + (int) round(20 * (1 - min(1, $nearest['distance_m'] / 700)));
            $candidates[] = $this->ranker->enrich($poi + [
                'route_km' => (float) ($nearest['point']['distance_km'] ?? 0),
                'progress_percent' => (float) ($nearest['point']['progress_percent'] ?? 0),
                'sequence_score' => $score,
                'distance_to_track_m' => (int) round($nearest['distance_m']),
                'source' => 'osm',
            ]);
        }

        foreach ((array) ($stats['gpx_waypoints'] ?? []) as $wpt) {
            if (empty($wpt['name']) || ! isset($wpt['lat'], $wpt['lon'])) {
                continue;
            }
            $nearest = Geo::nearest((float) $wpt['lat'], (float) $wpt['lon'], $track);
            if (! $nearest || $nearest['distance_m'] > 900) {
                continue;
            }
            $candidates[] = $this->ranker->enrich([
                'name' => (string) $wpt['name'], 'type' => (string) ($wpt['type'] ?? 'waypoint'),
                'lat' => (float) $wpt['lat'], 'lon' => (float) $wpt['lon'], 'score' => 88, 'confidence' => 92,
                'route_km' => (float) ($nearest['point']['distance_km'] ?? 0),
                'progress_percent' => (float) ($nearest['point']['progress_percent'] ?? 0),
                'sequence_score' => 96, 'distance_to_track_m' => (int) round($nearest['distance_m']),
                'source' => 'gpx_waypoint',
            ]);
        }

        usort($candidates, fn ($a, $b) => $a['progress_percent'] <=> $b['progress_percent'] ?: $b['sequence_score'] <=> $a['sequence_score']);
        $candidates = $this->dedupe($candidates);
        $startPoi = $this->endpoint($candidates, true);
        $finishPoi = $this->endpoint($candidates, false);
        $start = $startPoi['name'] ?? Geo::clean((string) ($geo['route_context']['authoritative_start'] ?? $geo['start_locality'] ?? ''));
        $finish = $finishPoi['name'] ?? Geo::clean((string) ($geo['route_context']['authoritative_end'] ?? $geo['end_locality'] ?? ''));
        $returns = ! empty($stats['is_loop']) || ! empty($geo['route_context']['returns_to_start_area']);
        if ($returns && $start !== '') {
            $finish = $start;
        }

        $rawWaypoints = [];
        $waypoints = [];
        $ignored = [];
        foreach ($candidates as $c) {
            $p = (float) $c['progress_percent'];
            if ($p <= 5 || $p >= 95) {
                continue;
            }
            if (Geo::same((string) $c['name'], $start) || Geo::same((string) $c['name'], $finish)) {
                continue;
            }
            $rawWaypoints[] = $c;
            if (empty($c['narrative_eligible'])) {
                $ignored[] = ['name' => $c['name'], 'type' => $c['type'], 'reason' => $c['landmark_ignore_reason'] ?: 'Δεν πέρασε το landmark threshold'];

                continue;
            }
            if (($c['sequence_score'] ?? 0) < 58) {
                continue;
            }
            $waypoints[] = $c;
            if (count($waypoints) >= 5) {
                break;
            }
        }
        usort($waypoints, fn ($a, $b) => $a['progress_percent'] <=> $b['progress_percent']);

        $sequence = [];
        if ($start !== '') {
            $sequence[] = ['role' => 'start', 'label' => $start, 'route_km' => 0, 'progress_percent' => 0, 'source' => $startPoi['source'] ?? 'geo', 'landmark_priority' => (int) ($startPoi['landmark_priority'] ?? 90)];
        }
        foreach ($waypoints as $w) {
            $sequence[] = [
                'role' => 'passage', 'label' => $w['name'], 'route_km' => round($w['route_km'], 1),
                'progress_percent' => round($w['progress_percent'], 1), 'type' => $w['type'],
                'category' => $w['landmark_category'], 'priority' => $w['landmark_priority'],
                'confidence' => (int) ($w['confidence'] ?? 0),
            ];
        }
        if (! empty($stats['high_point'])) {
            $hp = Geo::nearest((float) $stats['high_point']['lat'], (float) $stats['high_point']['lon'], $track);
            $sequence[] = [
                'role' => 'highest_point', 'label' => (int) ($stats['max_elevation_m'] ?? 0).' m',
                'route_km' => $hp ? round((float) ($hp['point']['distance_km'] ?? 0), 1) : null,
                'progress_percent' => $hp ? round((float) ($hp['point']['progress_percent'] ?? 0), 1) : null,
            ];
        }
        if ($finish !== '') {
            $sequence[] = ['role' => $returns ? 'return' : 'finish', 'label' => $finish, 'route_km' => round($distance, 1), 'progress_percent' => 100, 'source' => $finishPoi['source'] ?? 'geo', 'landmark_priority' => (int) ($finishPoi['landmark_priority'] ?? 90)];
        }
        usort($sequence, fn ($a, $b) => (float) ($a['progress_percent'] ?? 0) <=> (float) ($b['progress_percent'] ?? 0));

        return [
            'start' => $start,
            'finish' => $finish,
            'returns_to_start' => $returns,
            'waypoints' => $waypoints,
            'raw_waypoints' => $rawWaypoints,
            'ignored_landmarks' => $ignored,
            'title_landmarks' => array_values(array_filter($waypoints, fn ($x) => ! empty($x['title_eligible']))),
            'sequence' => $sequence,
            'confidence' => $this->confidence($startPoi, $finishPoi, $waypoints, $track),
            'narrative_rule' => $this->narrative($start, $finish, $returns, $waypoints),
            'candidate_count' => count($candidates),
            'landmark_count' => count($waypoints),
        ];
    }

    private function endpoint(array $items, bool $start): ?array
    {
        $best = null;
        foreach ($items as $x) {
            $p = (float) $x['progress_percent'];
            if (($start && $p > 6) || (! $start && $p < 94)) {
                continue;
            }
            if (empty($x['narrative_eligible']) || ! in_array((string) $x['type'], self::ENDPOINT_TYPES, true)) {
                continue;
            }
            $score = (int) ($x['sequence_score'] ?? 0) + (int) ($x['landmark_priority'] ?? 0);
            if (($x['source'] ?? '') === 'gpx_waypoint') {
                $score += 20;
            }
            if ($start && ($x['type'] ?? '') === 'trailhead') {
                $score += 25;
            }
            if (! $best || $score > $best['_endpoint_score']) {
                $x['_endpoint_score'] = $score;
                $best = $x;
            }
        }

        return $best;
    }

    private function dedupe(array $items): array
    {
        $out = [];
        $seen = [];
        foreach ($items as $x) {
            $k = Geo::norm((string) $x['name']);
            if ($k === '' || isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $out[] = $x;
        }

        return $out;
    }

    private function confidence(?array $start, ?array $finish, array $waypoints, array $track): int
    {
        $c = 45;
        if ($start) {
            $c += 20;
        }
        if ($finish) {
            $c += 18;
        }
        $c += min(10, count($waypoints) * 3);
        if (count($track) >= 30) {
            $c += 7;
        }

        return min(98, $c);
    }

    private function narrative(string $start, string $finish, bool $returns, array $waypoints): string
    {
        $via = array_map(fn ($x) => (string) $x['name'], $waypoints);
        $v = $via ? ' περνά διαδοχικά από '.implode(', ', $via) : '';
        if ($returns) {
            return 'Ξεκινά από '.$start.','.$v.' και επιστρέφει στο ίδιο σημείο ή στην ίδια περιοχή: '.$start.'.';
        }

        return 'Ξεκινά από '.$start.','.$v.' και καταλήγει σε '.$finish.'.';
    }
}
