<?php

namespace App\Services\TrailIntelligence\Activity;

final class MountaineeringActivity extends AbstractActivity
{
    public function key(): string
    {
        return 'mountaineering';
    }

    public function label(): string
    {
        return 'Ορειβασία';
    }

    public function analyze(array $stats, array $geo = [], array $pois = []): array
    {
        $d = (float) ($stats['distance_km'] ?? 0);
        $a = (float) ($stats['ascent_m'] ?? 0);
        $g = (float) ($stats['max_grade_percent'] ?? 0);
        $alt = (float) ($stats['max_elevation_m'] ?? 0);
        $mins = $this->minutes(max(.75, $d / 4.2 + $a / 500 + ($g >= 35 ? .35 : 0)));
        $score = ($d >= 14 ? 3 : ($d >= 8 ? 2 : 1))
            + ($a >= 1200 ? 5 : ($a >= 700 ? 3 : ($a >= 300 ? 2 : 1)))
            + ($g >= 40 ? 3 : ($g >= 30 ? 2 : 0))
            + ($alt >= 2200 ? 1 : 0);
        $label = $score >= 9 ? 'Πολύ απαιτητική' : ($score >= 6 ? 'Απαιτητική' : ($score >= 3 ? 'Μέτρια' : 'Εύκολη'));

        return $this->common($stats) + [
            'activity' => $this->key(),
            'activity_label' => $this->label(),
            'time' => $this->time($stats, $mins, 'Ορειβατικός κανόνας χρόνου', 82),
            'difficulty' => ['difficulty' => $label, 'difficulty_score' => $score, 'confidence' => $this->confidence($stats, 78), 'technicality_verified' => false, 'reasons' => []],
            'suitable_for' => 'Ορειβασία',
            'fitness_level' => $score >= 6 ? 'Πολύ καλή φυσική κατάσταση' : 'Καλή φυσική κατάσταση',
            'technical_difficulty' => 'Απαιτεί ανθρώπινη επιβεβαίωση',
            'exposure' => 'Δεν προκύπτει από το GPX',
            'equipment' => ['Ορειβατικά υποδήματα', 'Εξοπλισμός ανάλογος των συνθηκών'],
            'needs_activity_verification' => ['Τεχνικά περάσματα ή scrambling', 'Έκθεση', 'Ανάγκη για κράνος, κραμπόν ή πιολέ', 'Χειμερινές συνθήκες'],
        ];
    }

    public function promptRules(): array
    {
        return ['Γράψε ως ορειβατική διαδρομή και όχι ως απλή πεζοπορία.', 'Μην ισχυριστείς ότι απαιτούνται κραμπόν, πιολέ, σχοινί ή κράνος χωρίς επιβεβαιωμένα δεδομένα.', 'Τόνισε ότι τεχνικότητα και έκθεση χρειάζονται ανθρώπινο έλεγχο.'];
    }
}
