<?php

namespace App\Services\TrailIntelligence;

use App\Services\Ai\AiException;

/**
 * Post-AI draft normalization: deterministic fields always win over the AI.
 */
final class Validator
{
    public const LIST_FIELDS = ['highlights', 'tips', 'attention', 'best_season', 'used_pois', 'needs_verification'];

    public const DEFAULT_ATTENTION = 'Το περιεχόμενο αποτελεί προσχέδιο προς ανθρώπινο έλεγχο και όχι οδηγία πλοήγησης.';

    public const DEFAULT_VERIFICATION = ['Βατότητα και σήμανση του μονοπατιού', 'Τρέχουσες συνθήκες και τυχόν περιορισμοί πρόσβασης'];

    /**
     * @param  array<string, mixed>  $draft  AI draft (title, overview, route_description, highlights[], …)
     * @param  array<string, mixed>  $context  stored analysis {analysis, geo, …}
     * @return array<string, mixed>
     */
    public static function normalizeDraft(array $draft, array $context): array
    {
        foreach (self::LIST_FIELDS as $key) {
            $draft[$key] = self::listValue($draft[$key] ?? []);
        }
        foreach (['title', 'location', 'overview', 'route_description'] as $key) {
            $draft[$key] = is_scalar($draft[$key] ?? '') ? trim((string) ($draft[$key] ?? '')) : '';
        }

        $analysis = (array) ($context['analysis'] ?? []);
        $geo = (array) ($context['geo'] ?? []);
        $title = (array) ($analysis['title'] ?? []);
        $season = (array) ($analysis['season'] ?? []);

        $draft['difficulty'] = (string) ($analysis['difficulty']['difficulty'] ?? '');
        $draft['estimated_duration'] = (string) ($analysis['time']['duration'] ?? '');
        $draft['route_type'] = (string) ($analysis['route_type'] ?? '');
        $draft['suitable_for'] = (string) ($analysis['suitable_for'] ?? 'Πεζοπορία');
        $draft['best_season'] = array_values((array) ($season['seasons'] ?? []));
        if (! empty($geo['location'])) {
            $draft['location'] = (string) $geo['location'];
        }

        if ($draft['title'] === '' || self::isGenericTitle($draft['title']) || self::hasAdministrativeTitle($draft['title'])
            || self::wrongActivityTitle($draft['title'], (string) ($analysis['activity'] ?? 'hiking'))) {
            $draft['title'] = (string) ($title['title'] ?? 'Πεζοπορική διαδρομή');
        }

        if (count($draft['highlights']) < 2) {
            foreach ((array) ($title['ranked_pois'] ?? []) as $poi) {
                if (! empty($poi['name'])) {
                    $draft['highlights'][] = $poi['name'];
                }
                if (count($draft['highlights']) >= 4) {
                    break;
                }
            }
            if (! empty($geo['locality'])) {
                $draft['highlights'][] = (string) $geo['locality'];
            }
            $draft['highlights'] = self::listValue($draft['highlights']);
        }

        if (empty($draft['attention'])) {
            $draft['attention'] = [self::DEFAULT_ATTENTION];
        }
        if (empty($draft['needs_verification'])) {
            $draft['needs_verification'] = self::DEFAULT_VERIFICATION;
        }
        if (! empty($season['note'])) {
            $draft['needs_verification'][] = (string) $season['note'];
        }
        if (empty($analysis['difficulty']['technicality_verified'])) {
            $draft['needs_verification'][] = 'Η τεχνικότητα του εδάφους δεν προκύπτει μόνο από το GPX.';
        }
        foreach ((array) ($analysis['needs_activity_verification'] ?? []) as $item) {
            $draft['needs_verification'][] = $item;
        }
        $draft['needs_verification'] = self::listValue($draft['needs_verification']);

        return $draft;
    }

    /**
     * Provider-agnostic sanity check of the raw AI draft (legacy Gemini normalize_and_validate).
     *
     * @return array<string, mixed>
     *
     * @throws AiException when overview or route_description is empty
     */
    public static function sanitizeAiDraft(array $draft): array
    {
        $draft = array_merge([
            'title' => '', 'location' => '', 'overview' => '', 'route_description' => '',
            'highlights' => [], 'tips' => [], 'attention' => [], 'difficulty' => 'Μη προσδιορισμένο',
            'estimated_duration' => '', 'route_type' => 'Μη προσδιορισμένο', 'best_season' => [],
            'suitable_for' => '', 'used_pois' => [], 'needs_verification' => [],
        ], $draft);

        foreach (self::LIST_FIELDS as $field) {
            $value = $draft[$field];
            if (! is_array($value)) {
                $value = $value === '' || $value === null ? [] : [(string) $value];
            }
            $draft[$field] = array_values(array_filter(array_map(
                fn ($v) => is_scalar($v) ? trim(strip_tags((string) $v)) : '',
                $value
            ), fn ($v) => $v !== ''));
        }
        foreach (['title', 'location', 'overview', 'route_description', 'estimated_duration', 'suitable_for'] as $field) {
            $draft[$field] = is_scalar($draft[$field]) ? trim(strip_tags((string) $draft[$field])) : '';
        }
        if (! in_array($draft['difficulty'], ['Εύκολο', 'Μέτριο', 'Δύσκολο', 'Μη προσδιορισμένο'], true)) {
            $draft['difficulty'] = 'Μη προσδιορισμένο';
        }
        if (! in_array($draft['route_type'], ['Κυκλική', 'Από σημείο σε σημείο', 'Με επιστροφή από την ίδια διαδρομή', 'Μη προσδιορισμένο'], true)) {
            $draft['route_type'] = 'Μη προσδιορισμένο';
        }
        if ($draft['overview'] === '' || $draft['route_description'] === '') {
            throw new AiException('Το AI επέστρεψε ελλιπές draft. Δοκίμασε ξανά.');
        }

        return $draft;
    }

    /**
     * Trimmed, tag-free, case-insensitively unique list. Strings are split on newlines/commas.
     *
     * @return array<int, string>
     */
    public static function listValue(mixed $value): array
    {
        if (! is_array($value)) {
            $value = preg_split('/[\r\n,]+/u', (string) $value) ?: [];
        }
        $out = [];
        $seen = [];
        foreach ($value as $item) {
            if (! is_scalar($item)) {
                continue;
            }
            $item = trim(strip_tags((string) $item));
            $key = mb_strtolower($item);
            if ($item === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
        }

        return $out;
    }

    private static function hasAdministrativeTitle(string $title): bool
    {
        return (bool) preg_match('/\b(Δήμος|Δημοτική\s+Ενότητα|Περιφερειακή\s+Ενότητα|Περιφέρεια)\b/ui', $title);
    }

    private static function wrongActivityTitle(string $title, string $activity): bool
    {
        return match ($activity) {
            'mtb' => (bool) preg_match('/πεζοπορ/ui', $title),
            'mountaineering' => (bool) preg_match('/MTB|Trail Running/ui', $title),
            'trail_running' => (bool) preg_match('/πεζοπορ|MTB/ui', $title),
            default => false,
        };
    }

    private static function isGenericTitle(string $title): bool
    {
        return (bool) preg_match('/^(κυκλική\s+)?πεζοπορική\s+διαδρομή(?:\s+\d+[,.]?\d*\s*(χλμ|km))?$/ui', trim($title));
    }
}
