<?php

namespace App\Services\TrailIntelligence\Activity;

final class TrailRunningActivity extends AbstractActivity
{
    public function key(): string
    {
        return 'trail_running';
    }

    public function label(): string
    {
        return 'Trail Running';
    }

    public function analyze(array $stats, array $geo = [], array $pois = []): array
    {
        $d = (float) ($stats['distance_km'] ?? 0);
        $a = (float) ($stats['ascent_m'] ?? 0);
        $g = (float) ($stats['max_grade_percent'] ?? 0);
        $mins = $this->minutes(max(.3, $d / 8.0 + $a / 900 + ($g >= 35 ? .2 : 0)));
        $score = ($d >= 30 ? 4 : ($d >= 18 ? 3 : ($d >= 8 ? 2 : 1))) + ($a >= 1200 ? 4 : ($a >= 600 ? 3 : ($a >= 250 ? 2 : 1)));
        $label = $score >= 7 ? 'Δύσκολο' : ($score >= 4 ? 'Μέτριο' : 'Εύκολο');

        return $this->common($stats) + [
            'activity' => $this->key(),
            'activity_label' => $this->label(),
            'time' => $this->time($stats, $mins, 'Trail-running pace estimate', 70),
            'difficulty' => ['difficulty' => $label, 'difficulty_score' => $score, 'confidence' => $this->confidence($stats, 75), 'technicality_verified' => false, 'reasons' => []],
            'suitable_for' => 'Trail Running',
            'fitness_level' => match ($label) {
                'Δύσκολο' => 'Προχωρημένοι δρομείς',
                'Μέτριο' => 'Δρομείς με καλή φυσική κατάσταση',
                default => 'Αρχάριοι trail runners',
            },
            'technical_difficulty' => 'Δεν προκύπτει από το GPX',
            'equipment' => ['Παπούτσια trail running', 'Νερό'],
            'needs_activity_verification' => ['Τεχνικότητα εδάφους', 'Κατάσταση μονοπατιού', 'Σημεία ανεφοδιασμού'],
        ];
    }

    public function promptRules(): array
    {
        return ['Γράψε ως διαδρομή trail running και όχι ως πεζοπορία.', 'Μην επινοήσεις τρεξιμότητα ή τεχνικότητα εδάφους.'];
    }
}
