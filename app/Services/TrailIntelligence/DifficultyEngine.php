<?php

namespace App\Services\TrailIntelligence;

/**
 * Hiking difficulty score: distance + ascent + grade + hours + altitude.
 * ≥ 8 Δύσκολο, ≥ 3.5 Μέτριο, else Εύκολο.
 */
final class DifficultyEngine
{
    /**
     * @return array{difficulty: string, difficulty_score: float, confidence: int, reasons: array<int, string>, technicality_verified: bool}
     */
    public function calculate(array $stats, array $time): array
    {
        $distance = max(0.0, (float) ($stats['distance_km'] ?? 0));
        $ascent = max(0.0, (float) ($stats['ascent_m'] ?? 0));
        $maxGrade = max(0.0, (float) ($stats['max_grade_percent'] ?? 0));
        $maxElevation = max(0.0, (float) ($stats['max_elevation_m'] ?? 0));
        $hours = max(0.0, (float) ($time['duration_hours'] ?? 0));

        $score = 0.0;
        $reasons = [];

        if ($distance >= 20) {
            $score += 4;
            $reasons[] = 'πολύ μεγάλη απόσταση';
        } elseif ($distance >= 14) {
            $score += 3;
            $reasons[] = 'μεγάλη απόσταση';
        } elseif ($distance >= 8) {
            $score += 2;
            $reasons[] = 'μεσαία απόσταση';
        } elseif ($distance >= 5) {
            $score += 1;
        }

        if ($ascent >= 1400) {
            $score += 5;
            $reasons[] = 'πολύ μεγάλη θετική υψομετρική';
        } elseif ($ascent >= 900) {
            $score += 4;
            $reasons[] = 'μεγάλη θετική υψομετρική';
        } elseif ($ascent >= 500) {
            $score += 3;
            $reasons[] = 'σημαντική θετική υψομετρική';
        } elseif ($ascent >= 250) {
            $score += 2;
        } elseif ($ascent >= 100) {
            $score += 1;
        }

        if ($maxGrade >= 40) {
            $score += 3;
            $reasons[] = 'πολύ έντονες κλίσεις';
        } elseif ($maxGrade >= 30) {
            $score += 2;
            $reasons[] = 'έντονες κλίσεις';
        } elseif ($maxGrade >= 20) {
            $score += 1;
        }

        if ($hours >= 7) {
            $score += 2;
        } elseif ($hours >= 4.5) {
            $score += 1;
        }
        if ($maxElevation >= 2200) {
            $score += 1;
            $reasons[] = 'μεγάλο υψόμετρο';
        }

        $label = $score >= 8.0 ? 'Δύσκολο' : ($score >= 3.5 ? 'Μέτριο' : 'Εύκολο');

        $confidence = 94;
        if (empty($stats['max_grade_percent'])) {
            $confidence -= 12;
        }
        if (($stats['point_count'] ?? 0) < 100) {
            $confidence -= 8;
        }
        $confidence -= 8; // surface/technicality is not available from GPX alone

        return [
            'difficulty' => $label,
            'difficulty_score' => round($score, 1),
            'confidence' => max(55, min(96, $confidence)),
            'reasons' => array_values(array_unique($reasons)),
            'technicality_verified' => false,
        ];
    }

    /**
     * Legacy Greek label → Laravel route difficulty key (easy|moderate|hard), null when unknown.
     */
    public static function key(string $label): ?string
    {
        return match (trim($label)) {
            'Εύκολο', 'Εύκολη' => 'easy',
            'Μέτρια', 'Μέτριο', 'Μεσαίο' => 'moderate',
            'Δύσκολο', 'Δύσκολη', 'Απαιτητική', 'Πολύ απαιτητική' => 'hard',
            default => null,
        };
    }
}
