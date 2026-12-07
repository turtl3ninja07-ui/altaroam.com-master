<?php

namespace App\Services\TrailIntelligence;

use App\Services\TrailIntelligence\Support\Geo;

/**
 * Hiking time: Naismith (5 km/h + 1 h / 600 m) plus descent and grade
 * penalties, min 0.5 h, rounded to 5 minutes.
 */
final class TimeEngine
{
    /**
     * @return array{duration_minutes: int, duration_hours: float, duration: string, method: string, confidence: int}
     */
    public function calculate(array $stats): array
    {
        $distance = max(0.0, (float) ($stats['distance_km'] ?? 0));
        $ascent = max(0.0, (float) ($stats['ascent_m'] ?? 0));
        $descent = max(0.0, (float) ($stats['descent_m'] ?? 0));
        $maxGrade = max(0.0, (float) ($stats['max_grade_percent'] ?? 0));

        $naismith = ($distance / 5.0) + ($ascent / 600.0);
        $descentPenalty = $descent > 500 ? min(0.75, ($descent - 500) / 1400) : 0.0;
        $gradePenalty = $maxGrade >= 35 ? 0.35 : ($maxGrade >= 25 ? 0.20 : ($maxGrade >= 18 ? 0.10 : 0.0));
        $hours = max(0.5, $naismith + $descentPenalty + $gradePenalty);

        $minutes = (int) (round(($hours * 60) / 5) * 5);
        $confidence = 92;
        if (empty($stats['max_grade_percent'])) {
            $confidence -= 8;
        }
        if (($stats['point_count'] ?? 0) < 100) {
            $confidence -= 8;
        }
        if (($stats['max_elevation_m'] ?? null) === null) {
            $confidence -= 5;
        }

        return [
            'duration_minutes' => $minutes,
            'duration_hours' => round($minutes / 60, 2),
            'duration' => Geo::formatMinutes($minutes),
            'method' => 'Naismith με διορθώσεις κλίσης/κατάβασης',
            'confidence' => max(55, min(98, $confidence)),
        ];
    }
}
