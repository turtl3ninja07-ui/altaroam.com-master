<?php

namespace App\Services\Osm;

use Normalizer;

/**
 * Fuzzy comparison of Greek / Latin place names.
 *
 * Both scripts are reduced to the same phonetic Latin "skeleton" (accents stripped,
 * Greek transliterated, common romanisation variants folded: ou/u, ei/oi/y/η → i,
 * ch/kh/χ → h, ph/φ → f, x/ξ → ks, mp/μπ → b, nt/ντ → d …), so
 * "Καταφύγιο Χατζίδη", "Chatzidis refuge" and "Katafygio Hatzidi" all compare as equal.
 */
final class NameMatcher
{
    /** Generic words that say nothing about which refuge it is. */
    private const STOPWORDS = [
        'καταφύγιο', 'καταφυγιο', 'καταφύγιον', 'καταφύγια', 'ορειβατικό', 'ορειβατικο', 'ορειβατικού', 'χιονοδρομικό',
        'refuge', 'refugio', 'rifugio', 'hut', 'mountain', 'alpine', 'shelter', 'cabin', 'house', 'lodge',
        'katafygio', 'katafigio', 'kataphygio', 'katafygion', 'oreivatiko', 'orivatiko',
        'εοσ', 'σεο', 'εοοα', 'σεοα', 'eos', 'seo', 'hfmc', 'ελληνικός', 'ορειβατικός', 'σύλλογος', 'συλλογος', 'συλλόγου',
        'του', 'της', 'των', 'το', 'η', 'ο', 'και', 'στο', 'στη', 'the', 'of', 'and', 'de', 'at',
        'όρος', 'ορος', 'oros', 'mt', 'mount', 'ορους', 'όρους',
        'ανάγκης', 'ανάγκη', 'emergency', 'bivouac', 'κοιτώνας', 'ξενώνας', 'katafygio', 'καταφυγίου',
    ];

    private const GREEK_DIGRAPHS = [
        'ου' => 'u', 'ει' => 'i', 'οι' => 'i', 'υι' => 'i', 'αι' => 'e', 'αυ' => 'av', 'ευ' => 'ev', 'ηυ' => 'iv',
        'μπ' => 'b', 'ντ' => 'd', 'γκ' => 'g', 'γγ' => 'g', 'γχ' => 'gh', 'τσ' => 'ts', 'τζ' => 'tz',
    ];

    private const GREEK = [
        'α' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'ζ' => 'z', 'η' => 'i', 'θ' => 'th',
        'ι' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'ks', 'ο' => 'o', 'π' => 'p',
        'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'i', 'φ' => 'f', 'χ' => 'h', 'ψ' => 'ps', 'ω' => 'o',
    ];

    /** Folds Latin romanisation variants (applied after the Greek map, so both scripts meet). */
    private const LATIN = [
        'ou' => 'u', 'ei' => 'i', 'oi' => 'i', 'ai' => 'e', 'y' => 'i', 'j' => 'i', 'w' => 'o',
        'ch' => 'h', 'kh' => 'h', 'ph' => 'f', 'x' => 'ks', 'c' => 'k', 'q' => 'k',
        'mp' => 'b', 'mb' => 'b', 'nt' => 'd', 'nd' => 'd', 'gk' => 'g', 'gg' => 'g', 'dh' => 'd',
        'au' => 'av', 'eu' => 'ev', 'af' => 'av', 'ef' => 'ev',
    ];

    /** Lowercase, accents stripped, punctuation → spaces. */
    public static function normalize(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text), 'UTF-8');
        $text = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
        $text = preg_replace('/\p{Mn}+/u', '', $text);
        $text = str_replace('ς', 'σ', $text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);

        return trim(preg_replace('/\s+/', ' ', $text));
    }

    /** Phonetic Latin skeleton of a (normalised or raw) name. */
    public static function skeleton(?string $text): string
    {
        $text = strtr(self::normalize($text), self::GREEK_DIGRAPHS);
        $text = strtr($text, self::GREEK);
        $text = strtr($text, self::LATIN);
        $text = preg_replace('/[^a-z0-9 ]+/', '', $text);

        return trim(preg_replace('/([a-z])\1+/', '$1', $text));
    }

    /**
     * Meaningful tokens: skeletons without generic words, initials (single letters,
     * "Γ.", "Α.") or trailing -s (nominative vs genitive: Χατζίδης / Χατζίδη).
     *
     * @return list<string>
     */
    public static function tokens(?string $text, array $extraStopwords = []): array
    {
        static $stop = null;
        $stop ??= array_flip(array_map(fn ($w) => self::skeleton($w), self::STOPWORDS));
        $extra = array_flip(array_map(fn ($w) => self::stem(self::skeleton($w)), $extraStopwords));

        $tokens = [];
        foreach (explode(' ', self::skeleton($text)) as $token) {
            if (strlen($token) < 3 || isset($stop[$token]) || ctype_digit($token)) {
                continue;
            }
            $token = self::stem($token);
            if (! isset($extra[$token])) {
                $tokens[] = $token;
            }
        }

        return array_values(array_unique($tokens));
    }

    private static function stem(string $token): string
    {
        return strlen($token) > 4 ? rtrim($token, 's') : $token;
    }

    /** Similarity of two tokens, 0…1 (normalised Levenshtein; prefix of ≥ 5 chars counts as near-equal). */
    public static function tokenSimilarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }
        $max = max(strlen($a), strlen($b));
        if ($max === 0) {
            return 0.0;
        }
        $score = 1 - levenshtein($a, $b) / $max;
        $short = min(strlen($a), strlen($b));
        if ($short >= 5 && (str_starts_with($a, $b) || str_starts_with($b, $a))) {
            $score = max($score, 0.85);
        }

        return max(0.0, $score);
    }

    /**
     * How well the tokens of $needle are covered by $haystack (weighted by token length),
     * blended with the reverse coverage so extra words in the other name cost a little.
     *
     * @param  list<string>  $needle
     * @param  list<string>  $haystack
     */
    public static function tokenSetSimilarity(array $needle, array $haystack): float
    {
        if (! $needle || ! $haystack) {
            return 0.0;
        }

        return 0.8 * self::coverage($needle, $haystack) + 0.2 * self::coverage($haystack, $needle);
    }

    private static function coverage(array $needle, array $haystack): float
    {
        $sum = 0.0;
        $weight = 0;
        foreach ($needle as $a) {
            $best = 0.0;
            foreach ($haystack as $b) {
                $best = max($best, self::tokenSimilarity($a, $b));
            }
            // weak token matches are noise, not partial evidence
            $sum += strlen($a) * ($best >= 0.7 ? $best : 0.0);
            $weight += strlen($a);
        }

        return $weight ? $sum / $weight : 0.0;
    }

    /** Similarity of two names (any script), 0…1. */
    public static function similarity(?string $a, ?string $b, array $extraStopwords = []): float
    {
        return self::tokenSetSimilarity(self::tokens($a, $extraStopwords), self::tokens($b, $extraStopwords));
    }
}
