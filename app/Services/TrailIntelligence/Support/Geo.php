<?php

namespace App\Services\TrailIntelligence\Support;

/**
 * Shared geometry and Greek place-name helpers used by the engines.
 */
final class Geo
{
    public const ADMIN_PREFIX = '/^(Δημοτική\s+Ενότητα|Δήμος|Περιφερειακή\s+Ενότητα|Περιφέρεια)\s+/ui';

    public const ADMIN_WORDS = '/\b(Δήμος|Δημοτική\s+Ενότητα|Περιφερειακή\s+Ενότητα|Περιφέρεια)\b/ui';

    /** Great-circle distance in metres. */
    public static function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = deg2rad($lat2 - $lat1);
        $dl = deg2rad($lon2 - $lon1);
        $x = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($x)));
    }

    /** Distance between two ['lat','lon'] arrays (999999 when one is missing). */
    public static function between(array $a, array $b): float
    {
        if (! isset($a['lat'], $a['lon'], $b['lat'], $b['lon'])) {
            return 999999;
        }

        return self::distance((float) $a['lat'], (float) $a['lon'], (float) $b['lat'], (float) $b['lon']);
    }

    /** Strips a leading Greek administrative prefix ("Δήμος Φλώρινας" → "Φλώρινας") and collapses whitespace. */
    public static function clean(string $value): string
    {
        $value = preg_replace(self::ADMIN_PREFIX, '', $value) ?: $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /** True when the text contains a Greek administrative word (never allowed in titles). */
    public static function isAdministrative(string $value): bool
    {
        return (bool) preg_match(self::ADMIN_WORDS, $value);
    }

    /** Lowercase letters/digits only. */
    public static function norm(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?: '');
    }

    /** Loose equality: equal or one contains the other after normalization. */
    public static function same(string $a, string $b): bool
    {
        $a = self::norm($a);
        $b = self::norm($b);

        return $a !== '' && $b !== '' && ($a === $b || str_contains($a, $b) || str_contains($b, $a));
    }

    /**
     * Nearest track point to a coordinate.
     *
     * @return array{distance_m: float, point: array<string, mixed>}|null
     */
    public static function nearest(float $lat, float $lon, array $track): ?array
    {
        $best = null;
        foreach ($track as $p) {
            if (! isset($p['lat'], $p['lon'])) {
                continue;
            }
            $d = self::distance($lat, $lon, (float) $p['lat'], (float) $p['lon']);
            if ($best === null || $d < $best['distance_m']) {
                $best = ['distance_m' => $d, 'point' => $p];
            }
        }

        return $best;
    }

    /** "1 ώρα 25 λεπτά" style duration. */
    public static function formatMinutes(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;
        if ($hours === 0) {
            return $mins.' λεπτά';
        }
        $h = $hours === 1 ? '1 ώρα' : $hours.' ώρες';

        return $mins === 0 ? $h : $h.' '.$mins.' λεπτά';
    }
}
