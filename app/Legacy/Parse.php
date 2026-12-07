<?php

namespace App\Legacy;

/**
 * Parsers for the free-text values stored in WordPress meta
 * ("14.8 χιλιόμετρα", "2 ώρες 10 λεπτά", "+1000, -1490", serialized PHP…).
 */
class Parse
{
    public static function nullable(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return $value === '' || $value === null ? null : $value;
    }

    /** Safe PHP unserialize (no objects); JSON strings are decoded too. */
    public static function unserialize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value === '' ? null : $value;
        }
        if (preg_match('/^(a|s|i|b|d|O|N):/', $value)) {
            $result = @unserialize($value, ['allowed_classes' => false]);

            return $result === false && $value !== 'b:0;' ? null : $result;
        }
        if (in_array($value[0], ['[', '{'], true)) {
            $json = json_decode($value, true);

            return json_last_error() === JSON_ERROR_NONE ? $json : null;
        }

        return $value;
    }

    /** Newline / comma separated URL list. */
    public static function urls(?string $value): array
    {
        if (! $value) {
            return [];
        }

        return collect(preg_split('/[\r\n,]+/', $value))
            ->map(fn ($url) => trim($url))
            ->filter(fn ($url) => preg_match('#^https?://#i', $url))
            ->values()
            ->all();
    }

    public static function number(string $value): ?float
    {
        if (! preg_match('/\d+(?:[.,]\d+)?/', $value, $m)) {
            return null;
        }

        return (float) str_replace(',', '.', $m[0]);
    }

    public static function distanceKm(?string $raw): ?float
    {
        $km = $raw ? self::number($raw) : null;

        return $km ? round($km, 2) : null;
    }

    public static function durationMinutes(?string $raw): ?int
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        // "5 μέρες", "6 ημέρες": multi-day, total_days carries the meaning
        if (preg_match('/^(\d+)\s*(μέρ|ημέρ)/u', $raw, $m)) {
            return (int) $m[1] * 1440;
        }
        if (preg_match('/^(\d+):(\d{2})/', $raw, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        $hours = preg_match('/(\d+(?:[.,]\d+)?)\s*ώρ/u', $raw, $h) ? (float) str_replace(',', '.', $h[1]) : null;
        $minutes = preg_match('/(\d+)\s*λεπτ/u', $raw, $mm) ? (int) $mm[1] : null;
        if ($hours !== null || $minutes !== null) {
            return (int) round(($hours ?? 0) * 60 + ($minutes ?? 0));
        }
        // Bare number = hours ("1.5", "4", "5,2")
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*(-|\+|$)/', $raw, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 60);
        }

        return null;
    }

    /** @return array{0: ?int, 1: ?int} [ascent, descent] in metres */
    public static function elevation(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [null, null];
        }
        $int = fn (string $n) => (int) str_replace(['.', ','], '', $n);
        $num = '(\d{1,3}(?:[.,]\d{3})+|\d+)';

        if (preg_match("/Ανάβαση\s*{$num}/u", $raw, $up)) {
            $down = preg_match("/Κατάβαση\s*{$num}/u", $raw, $d) ? $int($d[1]) : null;

            return [$int($up[1]), $down];
        }
        $ascent = preg_match("/\+\s*{$num}/u", $raw, $up) ? $int($up[1]) : null;
        $descent = preg_match("/[-−]\s*{$num}/u", $raw, $d) ? $int($d[1]) : null;
        if ($ascent === null && $descent === null && preg_match("/^{$num}/u", $raw, $m)) {
            $ascent = $int($m[1]);
        }

        return [$ascent, $descent];
    }

    public static function difficulty(?string $raw): ?string
    {
        return match (mb_strtolower(trim((string) $raw))) {
            'εύκολο', 'εύκολη', 'easy' => 'easy',
            'μεσαίο', 'μέτριο', 'μέτρια', 'moderate', 'medium' => 'moderate',
            'δύσκολο', 'δύσκολη', 'hard', 'difficult' => 'hard',
            default => null,
        };
    }

    public static function wikilocId(?string $raw): ?int
    {
        return $raw && preg_match('/\d{5,}/', $raw, $m) ? (int) $m[0] : null;
    }

    public static function date(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw, $m)) {
            return $m[0];
        }
        // "17-19/07/2026", "5/7/2026": first day of a d[-d]/m/Y label
        if (preg_match('#(\d{1,2})(?:\s*[-–]\s*\d{1,2})?/(\d{1,2})/(\d{4})#u', $raw, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3])
                ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])
                : null;
        }

        return null;
    }

    public static function float(mixed $value): ?float
    {
        $value = self::nullable($value);

        return is_numeric($value) ? (float) $value : null;
    }

    public static function int(mixed $value): ?int
    {
        $value = self::nullable($value);

        return is_numeric($value) ? (int) $value : null;
    }

    public static function bool(mixed $value): bool
    {
        return in_array($value, [1, '1', true, 'true', 'yes', 'on'], true);
    }

    public static function slug(string $slug): string
    {
        return rawurldecode($slug);
    }
}
