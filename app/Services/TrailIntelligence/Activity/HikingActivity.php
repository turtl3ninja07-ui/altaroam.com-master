<?php

namespace App\Services\TrailIntelligence\Activity;

use App\Services\TrailIntelligence\DifficultyEngine;
use App\Services\TrailIntelligence\TimeEngine;

final class HikingActivity extends AbstractActivity
{
    public function key(): string
    {
        return 'hiking';
    }

    public function label(): string
    {
        return 'Πεζοπορία';
    }

    public function analyze(array $stats, array $geo = [], array $pois = []): array
    {
        $time = (new TimeEngine)->calculate($stats);
        $difficulty = (new DifficultyEngine)->calculate($stats, $time);

        return $this->common($stats) + [
            'activity' => $this->key(),
            'activity_label' => $this->label(),
            'time' => $time,
            'difficulty' => $difficulty,
            'suitable_for' => 'Πεζοπορία',
            'fitness_level' => match ($difficulty['difficulty']) {
                'Εύκολο' => 'Αρχάριοι',
                'Μέτριο' => 'Μέτρια φυσική κατάσταση',
                default => 'Καλή φυσική κατάσταση',
            },
            'technical_difficulty' => 'Δεν έχει επιβεβαιωθεί από το GPX',
            'equipment' => ['Πεζοπορικά παπούτσια', 'Νερό', 'Βασικός εξοπλισμός πεζοπορίας'],
        ];
    }

    public function promptRules(): array
    {
        return ['Γράψε ως πεζοπορική διαδρομή.', 'Μην παρουσιάζεις τεχνική δυσκολία εδάφους ως βεβαιότητα όταν δεν έχει επιβεβαιωθεί.'];
    }
}
