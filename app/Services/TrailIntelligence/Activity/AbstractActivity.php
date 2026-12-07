<?php

namespace App\Services\TrailIntelligence\Activity;

use App\Services\TrailIntelligence\Support\Geo;

abstract class AbstractActivity implements ActivityProfile
{
    protected function formatMinutes(int $minutes): string
    {
        return Geo::formatMinutes($minutes);
    }

    /** Rounds hours to 5 minutes. */
    protected function minutes(float $hours): int
    {
        return (int) (round($hours * 12) * 5);
    }

    protected function confidence(array $stats, int $base = 90): int
    {
        if ((int) ($stats['point_count'] ?? 0) < 100) {
            $base -= 10;
        }
        if (empty($stats['max_grade_percent'])) {
            $base -= 10;
        }

        return max(50, min(97, $base));
    }

    protected function time(array $stats, int $minutes, string $method, int $base): array
    {
        return [
            'duration_minutes' => $minutes,
            'duration_hours' => round($minutes / 60, 2),
            'duration' => $this->formatMinutes($minutes),
            'method' => $method,
            'confidence' => $this->confidence($stats, $base),
        ];
    }

    protected function common(array $stats): array
    {
        return [
            'route_type' => ! empty($stats['is_loop']) ? 'Κυκλική' : 'Από σημείο σε σημείο',
            'distance_km' => (float) ($stats['distance_km'] ?? 0),
            'ascent_m' => (int) ($stats['ascent_m'] ?? 0),
            'descent_m' => (int) ($stats['descent_m'] ?? 0),
            'max_grade_percent' => (float) ($stats['max_grade_percent'] ?? 0),
            'max_elevation_m' => (float) ($stats['max_elevation_m'] ?? 0),
        ];
    }
}
