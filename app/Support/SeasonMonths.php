<?php

namespace App\Support;

/**
 * Turns the free-text Greek `season` field of a route ("Άνοιξη – Φθινόπωρο",
 * "Μάιο με Νοέμβριο", "Τέλη άνοιξης έως φθινόπωρο"…) into month indexes 0–11,
 * for the 12-month "best season" strip on the route cards.
 * Text it cannot read gives an empty list ("season not declared").
 */
class SeasonMonths
{
    /** Seasons as month lists, in order. */
    private const SEASONS = [
        'ανοιξ' => [2, 3, 4],
        'καλοκαιρ' => [5, 6, 7],
        'φθιν' => [8, 9, 10],
        'χειμων' => [11, 0, 1],
    ];

    /** Month stems (accents removed, lower case). */
    private const MONTHS = ['ιανουαρ', 'φεβρουαρ', 'μαρτ', 'απριλ', 'μαι', 'ιουν', 'ιουλ', 'αυγουστ', 'σεπτεμβρ', 'οκτωβρ', 'νοεμβρ', 'δεκεμβρ'];

    /** @return int[] sorted month indexes */
    public static function months(?string $text): array
    {
        $t = self::normalize((string) $text);
        if ($t === '' || preg_match('/\d{1,2}\s*[\/.-]\s*\d{1,2}\s*[\/.-]\s*\d{2,4}/', $t)) {
            return [];
        }
        if (preg_match('/ολο\s+(το|τον)\s+χρονο|ολοχρονα|all year/u', $t)) {
            return range(0, 11);
        }

        // Every season / month mention with its position
        $tokens = [];
        foreach (self::SEASONS as $stem => $months) {
            if (preg_match_all('/(τελ\w*\s+|αρχ\w*\s+)?'.$stem.'\w*/u', $t, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as $i => [$word, $pos]) {
                    $tokens[] = ['pos' => $pos, 'end' => $pos + strlen($word), 'months' => $months, 'mod' => trim($m[1][$i][0] ?? '')];
                }
            }
        }
        foreach (self::MONTHS as $idx => $stem) {
            // "μαι" must not match inside other words
            if (preg_match_all('/(?<!\p{L})'.$stem.'\w*/u', $t, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as [$word, $pos]) {
                    $tokens[] = ['pos' => $pos, 'end' => $pos + strlen($word), 'months' => [$idx], 'mod' => ''];
                }
            }
        }
        if (! $tokens) {
            return [];
        }
        usort($tokens, fn ($a, $b) => $a['pos'] <=> $b['pos']);

        $result = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $a = $tokens[$i];
            $b = $tokens[$i + 1] ?? null;
            if ($b && preg_match('/^\s*(–|—|-|εωσ|μεχρι|με|ωσ)\s*$/u', substr($t, $a['end'], $b['pos'] - $a['end']))) {
                $result = array_merge($result, self::span(self::edge($a, true), self::edge($b, false)));
                $i++;

                continue;
            }
            $result = array_merge($result, self::trim($a));
        }

        $result = array_values(array_unique($result));
        sort($result);

        return $result;
    }

    /** First (or last) month of a token, honouring "τέλη" / "αρχή". */
    private static function edge(array $tok, bool $isStart): int
    {
        $m = $tok['months'];
        if (str_starts_with($tok['mod'], 'τελ')) {
            return end($m);
        }
        if (str_starts_with($tok['mod'], 'αρχ')) {
            return $m[0];
        }

        return $isStart ? $m[0] : end($m);
    }

    private static function trim(array $tok): array
    {
        $m = $tok['months'];
        if (str_starts_with($tok['mod'], 'τελ')) {
            return [end($m)];
        }
        if (str_starts_with($tok['mod'], 'αρχ')) {
            return [$m[0]];
        }

        return $m;
    }

    /** Months from $a to $b inclusive, wrapping over the new year. */
    private static function span(int $a, int $b): array
    {
        $out = [];
        for ($m = $a; ; $m = ($m + 1) % 12) {
            $out[] = $m;
            if ($m === $b || count($out) >= 12) {
                break;
            }
        }

        return $out;
    }

    private static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω', 'ς' => 'σ', '\'' => '', '’' => '']);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }
}
