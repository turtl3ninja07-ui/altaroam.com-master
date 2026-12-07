<?php

namespace App\Services\TrailIntelligence;

/**
 * Rule-based season estimate for Greece from the maximum elevation.
 */
final class SeasonEngine
{
    /**
     * @return array{seasons: array<int, string>, season: string, confidence: int, note: string}
     */
    public function calculate(array $stats, array $geo = []): array
    {
        $max = (float) ($stats['max_elevation_m'] ?? 0);
        $min = (float) ($stats['min_elevation_m'] ?? 0);
        $country = mb_strtolower((string) ($geo['country_code'] ?? $geo['country'] ?? 'gr'));

        if ($max >= 2200) {
            $seasons = ['Καλοκαίρι', 'Αρχές Φθινοπώρου'];
            $note = 'Το μεγάλο υψόμετρο αυξάνει την πιθανότητα χειμερινών συνθηκών εκτός θερινής περιόδου.';
        } elseif ($max >= 1500) {
            $seasons = ['Τέλη Άνοιξης', 'Καλοκαίρι', 'Αρχές Φθινοπώρου'];
            $note = 'Η εποχικότητα χρειάζεται επιβεβαίωση για χιόνι και κατάσταση μονοπατιού.';
        } elseif ($max >= 900) {
            $seasons = ['Άνοιξη', 'Καλοκαίρι', 'Φθινόπωρο'];
            $note = 'Σε θερμές περιόδους χρειάζεται έλεγχος έκθεσης και διαθεσιμότητας νερού.';
        } else {
            $seasons = ['Άνοιξη', 'Φθινόπωρο', 'Χειμώνας'];
            $note = 'Το καλοκαίρι μπορεί να είναι θερμό, ανάλογα με την έκθεση της διαδρομής.';
        }

        if ($country !== '' && ! str_contains($country, 'gr') && ! str_contains($country, 'ελλ') && ! str_contains($country, 'greece')) {
            $note = 'Η εποχή είναι αρχική εκτίμηση βάσει υψομέτρου και χρειάζεται τοπική επιβεβαίωση.';
        }

        return [
            'seasons' => $seasons,
            'season' => implode(', ', $seasons),
            'confidence' => ($max || $min) ? 72 : 50,
            'note' => $note,
        ];
    }
}
