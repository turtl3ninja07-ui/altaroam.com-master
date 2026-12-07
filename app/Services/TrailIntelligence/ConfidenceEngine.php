<?php

namespace App\Services\TrailIntelligence;

/**
 * Overall Trail Confidence: gpx·.25 + geo·.2 + pois·.1 + difficulty·.15 + time·.15 + season·.05 + title·.1.
 */
final class ConfidenceEngine
{
    /**
     * @return array{overall: int, gpx: int, geo: int, pois: int, difficulty: int, time: int, season: int, title: int}
     */
    public function calculate(array $stats, array $geo, array $pois, array $analysis): array
    {
        $gpx = 100;
        if (($stats['point_count'] ?? 0) < 100) {
            $gpx -= 15;
        }
        if (($stats['max_elevation_m'] ?? null) === null) {
            $gpx -= 20;
        }
        if (empty($stats['max_grade_percent'])) {
            $gpx -= 10;
        }

        $geoScore = (int) ($geo['confidence'] ?? 0);
        $poiScore = empty($pois) ? 35 : min(95, 50 + count($pois) * 6);
        $difficulty = (int) ($analysis['difficulty']['confidence'] ?? 0);
        $time = (int) ($analysis['time']['confidence'] ?? 0);
        $season = (int) ($analysis['season']['confidence'] ?? 0);
        $title = (int) ($analysis['title']['confidence'] ?? 0);
        $overall = (int) round($gpx * 0.25 + $geoScore * 0.2 + $poiScore * 0.1 + $difficulty * 0.15 + $time * 0.15 + $season * 0.05 + $title * 0.1);

        $clamp = fn (int $v): int => max(0, min(100, $v));

        return [
            'overall' => $clamp($overall), 'gpx' => $clamp($gpx), 'geo' => $clamp($geoScore), 'pois' => $clamp($poiScore),
            'difficulty' => $clamp($difficulty), 'time' => $clamp($time), 'season' => $clamp($season), 'title' => $clamp($title),
        ];
    }
}
