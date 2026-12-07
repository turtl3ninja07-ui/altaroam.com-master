<?php

namespace App\Services\TrailIntelligence\Activity;

final class MtbActivity extends AbstractActivity
{
    public function key(): string
    {
        return 'mtb';
    }

    public function label(): string
    {
        return 'MTB';
    }

    public function analyze(array $stats, array $geo = [], array $pois = []): array
    {
        $d = (float) ($stats['distance_km'] ?? 0);
        $a = (float) ($stats['ascent_m'] ?? 0);
        $g = (float) ($stats['max_grade_percent'] ?? 0);
        $speed = $g >= 30 ? 9.0 : ($a / max(1, $d) >= 35 ? 10.5 : 13.0);
        $mins = $this->minutes(max(.4, $d / $speed + $a / 1100));
        $physical = ($d >= 45 ? 4 : ($d >= 25 ? 3 : ($d >= 12 ? 2 : 1))) + ($a >= 1400 ? 4 : ($a >= 800 ? 3 : ($a >= 350 ? 2 : 1)));
        $physicalLabel = $physical >= 7 ? 'Δύσκολη' : ($physical >= 4 ? 'Μέτρια' : 'Εύκολη');
        $technicalScore = $g >= 40 ? 4 : ($g >= 30 ? 3 : ($g >= 20 ? 2 : 1));
        $technicalLabel = $technicalScore >= 4 ? 'Πιθανώς δύσκολη' : ($technicalScore >= 3 ? 'Πιθανώς μέτρια' : 'Δεν μπορεί να επιβεβαιωθεί');
        $discipline = $d >= 35 && $g < 30 ? 'XC / Marathon' : ($g >= 35 ? 'Trail / Enduro (προς επιβεβαίωση)' : 'XC / Trail');

        return $this->common($stats) + [
            'activity' => $this->key(),
            'activity_label' => $this->label(),
            'time' => $this->time($stats, $mins, 'MTB riding-time estimate', 72),
            'difficulty' => ['difficulty' => $physicalLabel, 'difficulty_score' => $physical, 'confidence' => $this->confidence($stats, 76), 'technicality_verified' => false, 'reasons' => []],
            'suitable_for' => 'MTB',
            'fitness_level' => match ($physicalLabel) {
                'Δύσκολη' => 'Προχωρημένοι αναβάτες',
                'Μέτρια' => 'Αναβάτες με καλή φυσική κατάσταση',
                default => 'Αναβάτες βασικού επιπέδου',
            },
            'discipline' => $discipline,
            'physical_difficulty' => $physicalLabel,
            'technical_difficulty' => $technicalLabel,
            'bike_type' => $g >= 35 ? 'Full suspension προτεινόμενο — προς επιβεβαίωση' : 'Hardtail / Full suspension',
            'surface' => 'Δεν προκύπτει αξιόπιστα από το GPX',
            'rideability' => 'Δεν προκύπτει από το GPX',
            'hike_a_bike' => 'Δεν προκύπτει από το GPX',
            'equipment' => ['Κράνος MTB', 'Κιτ επισκευής', 'Νερό'],
            'needs_activity_verification' => ['Τύπος επιφάνειας', 'Τεχνικά περάσματα και καταβάσεις', 'Rideability και hike-a-bike', 'Καταλληλότητα για συγκεκριμένο τύπο ποδηλάτου'],
        ];
    }

    public function promptRules(): array
    {
        return ['Γράψε ως διαδρομή ορεινής ποδηλασίας και χρησιμοποίησε ορολογία κατανοητή σε MTB αναβάτες.', 'Ξεχώρισε φυσική από τεχνική δυσκολία.', 'Μην επινοήσεις επιφάνεια, singletrack, άλματα, drops, rideability ή hike-a-bike.'];
    }
}
