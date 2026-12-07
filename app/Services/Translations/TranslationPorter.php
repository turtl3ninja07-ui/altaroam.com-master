<?php

namespace App\Services\Translations;

use App\Models\Action;
use App\Models\Activity;
use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\RouteStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Portable translation files: export translatable content (Greek source + current
 * translation) as JSON keyed by type + id, and import it back into any database
 * that shares the same ids (local and production were imported from the same
 * WordPress data). Each field carries a hash of its Greek source so an import
 * skips fields whose source text changed after the export.
 */
class TranslationPorter
{
    /** @var array<string, class-string<Model>> */
    public const TYPES = [
        'route' => Route::class,
        'route_stage' => RouteStage::class,
        'refuge' => Refuge::class,
        'guide' => Guide::class,
        'guide_section' => GuideSection::class,
        'action' => Action::class,
        'organization' => Organization::class,
        'route_region' => RouteRegion::class,
        'refuge_region' => RefugeRegion::class,
        'activity' => Activity::class,
    ];

    /** Child rows get fresh auto-increment ids on every WordPress import: match them by parent + position. */
    private const CHILD_KEYS = ['route_stage' => 'route_id', 'guide_section' => 'guide_id'];

    public static function hash(string $source): string
    {
        return substr(hash('sha256', self::normalize($source)), 0, 16);
    }

    /**
     * The Greek source of a field as text. Array/JSON-cast fields (organisation
     * projects, timeline …) are exported as pretty-printed JSON; their
     * translation must be JSON of the same shape.
     */
    public static function sourceText(Model $model, string $field): ?string
    {
        $value = $model->getAttribute($field);
        if ($model->isJsonTranslatable($field)) {
            return is_array($value) && $value !== [] ? json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        }

        return is_string($value) ? $value : null;
    }

    /** Same keys and nesting, same non-text values and URLs: only human text may differ. */
    private static function sameShape(mixed $source, mixed $translation): bool
    {
        if (is_array($source)) {
            // key order is not significant (MySQL JSON columns reorder keys)
            if (! is_array($translation) || count($source) !== count($translation) || array_diff_key($source, $translation) !== []) {
                return false;
            }
            foreach ($source as $key => $value) {
                if (! self::sameShape($value, $translation[$key])) {
                    return false;
                }
            }

            return true;
        }
        if (is_string($source)) {
            return is_string($translation) && (! preg_match('~^(https?:|/|www\.)~i', trim($source)) || $source === $translation);
        }

        return $source === $translation;
    }

    private static function normalize(string $source): string
    {
        return trim(str_replace("\r\n", "\n", $source));
    }

    /**
     * @return list<array{type: string, id: int, fields: array<string, array{source: string, source_hash: string, translation: ?string}>}>
     */
    public function export(string $locale, bool $missingOnly = false, ?string $status = 'published'): array
    {
        $rows = [];
        foreach (self::TYPES as $type => $class) {
            $query = $this->scope($type, $class::query(), $status)->with('translations')->orderBy('id');
            foreach ($query->cursor() as $model) {
                $fields = [];
                foreach ($model->translatableFields() as $field) {
                    $source = self::sourceText($model, $field);
                    if ($source === null || trim($source) === '') {
                        continue;
                    }
                    $translation = $model->translationFor($locale, $field);
                    $translation = filled($translation) ? $translation : null;
                    if ($translation !== null && $model->isJsonTranslatable($field) && is_array($decoded = json_decode($translation, true))) {
                        $translation = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                    if ($missingOnly && $translation !== null) {
                        continue;
                    }
                    $fields[$field] = [
                        'source' => $source,
                        'source_hash' => self::hash($source),
                        'translation' => $translation,
                    ];
                }
                if ($fields !== []) {
                    $row = ['type' => $type, 'id' => (int) $model->getKey()];
                    if ($parent = self::CHILD_KEYS[$type] ?? null) {
                        $row['parent_id'] = (int) $model->{$parent};
                        $row['position'] = (int) $model->position;
                    }
                    $rows[] = $row + ['fields' => $fields];
                }
            }
        }

        return $rows;
    }

    private function scope(string $type, Builder $query, ?string $status): Builder
    {
        if ($status === null || $status === '' || $status === 'all') {
            return $query;
        }

        return match ($type) {
            'route_stage' => $query->whereIn('route_id', Route::query()->where('status', $status)->select('id')),
            'guide_section' => $query->whereIn('guide_id', Guide::query()->where('status', $status)->select('id')),
            'route', 'refuge', 'guide', 'action', 'organization' => $query->where('status', $status),
            default => $query, // regions and activities have no status
        };
    }

    /**
     * Apply a decoded translation file. Never throws for bad rows: each item is
     * applied in its own transaction and problems are collected in the report.
     *
     * @param  array<mixed>  $rows
     * @return array{applied: int, items: int, unchanged: int, existing: int, source_changed: list<string>, unknown: list<string>, invalid: list<string>, errors: list<string>, per_type: array<string, int>}
     */
    public function import(array $rows, string $locale, bool $dryRun = false, bool $overwrite = false, bool $force = false): array
    {
        $report = ['applied' => 0, 'items' => 0, 'unchanged' => 0, 'existing' => 0, 'source_changed' => [], 'unknown' => [], 'invalid' => [], 'errors' => [], 'per_type' => []];

        foreach ($rows as $index => $row) {
            $type = is_array($row) ? ($row['type'] ?? null) : null;
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            $label = (is_string($type) ? $type : '?').'#'.(is_scalar($id) ? $id : '?');

            if (! is_string($type) || ! isset(self::TYPES[$type]) || ! is_numeric($id) || ! is_array($row['fields'] ?? null)) {
                $report['invalid'][] = "row {$index} ({$label}): unknown type or malformed row";

                continue;
            }

            $class = self::TYPES[$type];
            $parent = self::CHILD_KEYS[$type] ?? null;
            $model = $parent && isset($row['parent_id'], $row['position'])
                ? $class::query()->with('translations')->where($parent, (int) $row['parent_id'])->where('position', (int) $row['position'])->first()
                : $class::query()->with('translations')->find((int) $id);
            if (! $model) {
                $report['unknown'][] = $label;

                continue;
            }

            $pending = [];
            foreach ($row['fields'] as $field => $data) {
                if (! in_array($field, $model->translatableFields(), true)) {
                    $report['invalid'][] = "{$label}.{$field}: not a translatable field";

                    continue;
                }
                $value = is_array($data) ? ($data['translation'] ?? null) : null;
                if (! is_string($value) || trim($value) === '') {
                    continue; // nothing to apply
                }
                $current = self::sourceText($model, $field);
                $expected = is_array($data) ? ($data['source_hash'] ?? (isset($data['source']) && is_string($data['source']) ? self::hash($data['source']) : null)) : null;
                if (! $force && $expected !== null && self::hash((string) $current) !== $expected) {
                    $report['source_changed'][] = "{$label}.{$field}";

                    continue;
                }
                if ($model->isJsonTranslatable($field)) {
                    $decoded = json_decode($value, true);
                    if (! is_array($decoded) || ! self::sameShape($model->getAttribute($field), $decoded)) {
                        $report['invalid'][] = "{$label}.{$field}: translation is not JSON of the same shape as the source";

                        continue;
                    }
                    $value = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $existing = $model->translationFor($locale, $field);
                if (filled($existing)) {
                    if ($existing === $value) {
                        $report['unchanged']++;

                        continue;
                    }
                    if (! $overwrite) {
                        $report['existing']++;

                        continue;
                    }
                }
                $pending[$field] = $value;
            }

            if ($pending === []) {
                continue;
            }

            if ($dryRun) {
                $report['applied'] += count($pending);
                $report['items']++;
                $report['per_type'][$type] = ($report['per_type'][$type] ?? 0) + 1;

                continue;
            }

            try {
                DB::transaction(function () use ($model, $pending, $locale) {
                    foreach ($pending as $field => $value) {
                        $model->setTranslation($locale, $field, $value);
                    }
                });
                $report['applied'] += count($pending);
                $report['items']++;
                $report['per_type'][$type] = ($report['per_type'][$type] ?? 0) + 1;
            } catch (Throwable $e) {
                $report['errors'][] = "{$label}: ".$e->getMessage();
            }
        }

        return $report;
    }
}
