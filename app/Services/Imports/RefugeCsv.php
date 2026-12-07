<?php

namespace App\Services\Imports;

use App\Admin\Support\Greeklish;
use App\Models\ImportLog;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Refuge CSV export / import (preview diff → apply).
 *
 * Matching: id, else slug, else normalized title. Empty cells never blank an
 * existing value unless $clear is set (title/slug are never cleared).
 * Unknown regions are row errors unless $createRegions is set.
 */
class RefugeCsv
{
    public const STATUSES = ['published', 'draft', 'pending', 'private'];

    /** Column → refuge attribute (null = handled specially). */
    private const FIELDS = [
        'title' => 'title',
        'slug' => 'slug',
        'region' => null,
        'mountain' => 'mountain',
        'location' => 'location',
        'elevation_m' => 'elevation_m',
        'beds' => 'beds_raw',
        'status' => 'status',
        'notes' => 'notes',
        'contact_info' => 'contact_info',
        'latitude' => 'latitude',
        'longitude' => 'longitude',
        'title_en' => null,
    ];

    public static function hasCoordinates(): bool
    {
        return Schema::hasColumn('refuges', 'latitude') && Schema::hasColumn('refuges', 'longitude');
    }

    /** @return list<string> */
    public static function headers(): array
    {
        $headers = ['id', 'title', 'slug', 'region', 'mountain', 'location', 'elevation_m', 'beds', 'status', 'notes', 'contact_info'];
        if (self::hasCoordinates()) {
            array_push($headers, 'latitude', 'longitude');
        }
        $headers[] = 'title_en';

        return $headers;
    }

    public function export(): string
    {
        $coords = self::hasCoordinates();
        $rows = Refuge::query()->with(['region', 'translations'])->orderBy('id')->get()->map(function (Refuge $r) use ($coords) {
            $row = [$r->id, $r->title, $r->slug, $r->region?->slug, $r->mountain, $r->location, $r->elevation_m, $r->beds_raw, $r->status, $r->notes, $r->contact_info];
            if ($coords) {
                array_push($row, $r->latitude, $r->longitude);
            }
            $row[] = $r->translationFor('en', 'title');

            return $row;
        });

        return Csv::build(self::headers(), $rows);
    }

    /**
     * Diff of the CSV against the database.
     *
     * @return array{rows: list<array>, counts: array{new: int, changed: int, unchanged: int, errors: int}, unknown_regions: list<string>}
     */
    public function preview(string $body, bool $clear = false, bool $createRegions = false): array
    {
        $rows = Csv::rows($body);
        if (! $rows) {
            throw new ImportException('Το CSV δεν περιέχει γραμμές δεδομένων.');
        }
        $headers = array_map(fn ($h) => mb_strtolower(trim($h)), array_keys($rows[0]));
        if (! in_array('title', $headers, true) && ! in_array('id', $headers, true) && ! in_array('slug', $headers, true)) {
            throw new ImportException('Το CSV χρειάζεται τουλάχιστον μία από τις στήλες id, slug, title.');
        }

        $coords = self::hasCoordinates();
        $refuges = Refuge::query()->with(['region', 'translations'])->get();
        $byId = $refuges->keyBy('id');
        $bySlug = $refuges->keyBy('slug');
        $byTitle = $refuges->groupBy(fn (Refuge $r) => self::normalize($r->title));
        $regions = RefugeRegion::query()->get();
        $seen = [];
        $unknownRegions = [];
        $out = [];
        $counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'errors' => 0];

        foreach ($rows as $i => $raw) {
            $row = [];
            foreach ($raw as $k => $v) {
                $row[mb_strtolower(trim((string) $k))] = trim((string) $v);
            }
            $line = $i + 2;
            $errors = [];

            // --- match
            $refuge = null;
            $matchedBy = null;
            if (($row['id'] ?? '') !== '') {
                if (ctype_digit($row['id']) && $byId->has((int) $row['id'])) {
                    [$refuge, $matchedBy] = [$byId[(int) $row['id']], 'id'];
                } else {
                    $errors[] = "Δεν υπάρχει καταφύγιο με id {$row['id']}.";
                }
            }
            if (! $refuge && ! $errors && ($row['slug'] ?? '') !== '' && $bySlug->has($row['slug'])) {
                [$refuge, $matchedBy] = [$bySlug[$row['slug']], 'slug'];
            }
            if (! $refuge && ! $errors && ($row['title'] ?? '') !== '') {
                $candidates = $byTitle->get(self::normalize($row['title']), collect());
                if ($candidates->count() === 1) {
                    [$refuge, $matchedBy] = [$candidates->first(), 'title'];
                } elseif ($candidates->count() > 1) {
                    $errors[] = 'Ο τίτλος ταιριάζει σε '.$candidates->count().' καταφύγια· βάλε id ή slug.';
                }
            }
            if ($refuge && isset($seen[$refuge->id])) {
                $errors[] = "Το καταφύγιο #{$refuge->id} εμφανίζεται ξανά στη γραμμή {$seen[$refuge->id]}.";
            }
            if ($refuge) {
                $seen[$refuge->id] = $line;
            }
            if (! $refuge && ! $errors && ($row['title'] ?? '') === '') {
                $errors[] = 'Νέο καταφύγιο χωρίς τίτλο.';
            }

            // --- values
            $changes = [];
            $set = function (string $field, mixed $old, mixed $new) use (&$changes) {
                if ((string) ($old ?? '') !== (string) ($new ?? '')) {
                    $changes[$field] = ['old' => $old, 'new' => $new];
                }
            };

            foreach (self::FIELDS as $column => $attribute) {
                if (! array_key_exists($column, $row) || $attribute === null) {
                    continue;
                }
                if (in_array($column, ['latitude', 'longitude'], true) && ! $coords) {
                    continue;
                }
                $value = $row[$column];
                $old = $refuge?->{$attribute};
                if ($value === '') {
                    if ($refuge && $clear && ! in_array($column, ['title', 'slug', 'status'], true) && filled($old)) {
                        $set($attribute, $old, null);
                    }

                    continue;
                }
                switch ($column) {
                    case 'elevation_m':
                        if (! preg_match('/^-?\d{1,4}$/', str_replace(['.', ' ', 'm'], '', $value))) {
                            $errors[] = "Μη έγκυρο υψόμετρο «{$value}».";

                            continue 2;
                        }
                        $value = (int) str_replace(['.', ' ', 'm'], '', $value);
                        break;
                    case 'status':
                        if (! in_array($value, self::STATUSES, true)) {
                            $errors[] = "Μη έγκυρη κατάσταση «{$value}» (".implode('/', self::STATUSES).').';

                            continue 2;
                        }
                        break;
                    case 'latitude':
                    case 'longitude':
                        $limit = $column === 'latitude' ? 90 : 180;
                        $value = str_replace(',', '.', $value);
                        if (! is_numeric($value) || abs((float) $value) > $limit) {
                            $errors[] = "Μη έγκυρο {$column} «{$value}».";

                            continue 2;
                        }
                        $value = round((float) $value, 7);
                        $old = $old === null ? null : round((float) $old, 7);
                        break;
                    case 'slug':
                        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value)) {
                            $errors[] = "Μη έγκυρο slug «{$value}».";

                            continue 2;
                        }
                        $owner = $bySlug->get($value);
                        if ($owner && $owner->id !== $refuge?->id) {
                            if ($matchedBy === 'id' || ! $refuge) {
                                $errors[] = "Το slug «{$value}» ανήκει ήδη στο καταφύγιο #{$owner->id}.";
                            }

                            continue 2;
                        }
                        break;
                    default:
                        $value = Str::limit($value, 250, '');
                }
                $set($attribute, $old, $value);
            }

            // Region: slug or name
            if (($row['region'] ?? '') !== '') {
                $region = $regions->first(fn (RefugeRegion $r) => $r->slug === $row['region'] || self::normalize($r->name) === self::normalize($row['region']));
                if (! $region) {
                    $unknownRegions[$row['region']] = true;
                    if ($createRegions) {
                        $set('refuge_region_id', $refuge?->refuge_region_id, 'new:'.$row['region']);
                    } else {
                        $errors[] = "Άγνωστη περιοχή «{$row['region']}».";
                    }
                } else {
                    $set('refuge_region_id', $refuge?->refuge_region_id, $region->id);
                }
            } elseif ($refuge && $clear && $refuge->refuge_region_id && array_key_exists('region', $row)) {
                $set('refuge_region_id', $refuge->refuge_region_id, null);
            }

            if (array_key_exists('title_en', $row)) {
                $old = $refuge?->translationFor('en', 'title');
                if ($row['title_en'] !== '') {
                    $set('title_en', $old, Str::limit($row['title_en'], 250, ''));
                } elseif ($refuge && $clear && filled($old)) {
                    $set('title_en', $old, null);
                }
            }

            $action = $errors ? 'error' : (! $refuge ? 'new' : ($changes ? 'changed' : 'unchanged'));
            $counts[$action === 'error' ? 'errors' : $action]++;
            $out[] = [
                'line' => $line,
                'action' => $action,
                'refuge_id' => $refuge?->id,
                'matched_by' => $matchedBy,
                'title' => $refuge?->title ?? ($row['title'] ?? ''),
                'changes' => $changes,
                'errors' => $errors,
            ];
        }

        return ['rows' => $out, 'counts' => $counts, 'unknown_regions' => array_keys($unknownRegions)];
    }

    /**
     * Applies a preview (new + changed rows) and writes an import log.
     *
     * @return ImportLog the log row (counts in created/updated/unchanged/failed)
     */
    public function apply(string $body, bool $clear, bool $createRegions, ?int $userId, ?string $fileName = null, string $origin = 'admin'): ImportLog
    {
        $preview = $this->preview($body, $clear, $createRegions);
        $created = $updated = 0;

        DB::transaction(function () use ($preview, &$created, &$updated) {
            $newRegions = [];
            foreach ($preview['rows'] as $row) {
                if (! in_array($row['action'], ['new', 'changed'], true)) {
                    continue;
                }
                $values = array_map(fn ($c) => $c['new'], $row['changes']);
                $titleEn = array_key_exists('title_en', $values) ? $values['title_en'] : false;
                unset($values['title_en']);

                if (is_string($values['refuge_region_id'] ?? null) && str_starts_with($values['refuge_region_id'], 'new:')) {
                    $name = Str::limit(substr($values['refuge_region_id'], 4), 190, '');
                    $newRegions[$name] ??= RefugeRegion::create(['name' => $name, 'slug' => Greeklish::unique($name, 'refuge_regions')]);
                    $values['refuge_region_id'] = $newRegions[$name]->id;
                }
                if (array_key_exists('refuge_region_id', $values)) {
                    $values['region_name'] = $values['refuge_region_id'] ? RefugeRegion::find($values['refuge_region_id'])?->name : null;
                }
                if (array_key_exists('elevation_m', $values)) {
                    $values['elevation_raw'] = $values['elevation_m'] === null ? null : (string) $values['elevation_m'];
                }

                if ($row['action'] === 'new') {
                    $values['slug'] ??= Greeklish::unique((string) $values['title'], 'refuges');
                    $values['status'] ??= 'draft';
                    $refuge = Refuge::create($values);
                    $created++;
                } else {
                    $refuge = Refuge::findOrFail($row['refuge_id']);
                    if ($values) {
                        $refuge->forceFill($values)->save();
                    }
                    $updated++;
                }
                if ($titleEn !== false) {
                    $refuge->setTranslation('en', 'title', $titleEn);
                }
            }
        });

        return ImportLog::create([
            'type' => ImportLog::TYPE_REFUGES_CSV,
            'batch' => (string) Str::uuid(),
            'user_id' => $userId,
            'origin' => $origin,
            'status' => 'done',
            'file_name' => $fileName ? Str::limit($fileName, 250, '') : null,
            'total' => count($preview['rows']),
            'processed' => count($preview['rows']),
            'created_count' => $created,
            'updated_count' => $updated,
            'unchanged_count' => $preview['counts']['unchanged'],
            'failed_count' => $preview['counts']['errors'],
            'options' => ['clear' => $clear, 'create_regions' => $createRegions],
            'results' => array_values(array_filter($preview['rows'], fn ($r) => $r['action'] !== 'unchanged')),
            'started_at' => now(),
            'finished_at' => now(),
        ]);
    }

    public static function normalize(string $title): string
    {
        return Greeklish::slug(trim($title));
    }

    /** Human label for a diff field. */
    public static function label(string $field): string
    {
        return [
            'title' => 'Τίτλος', 'slug' => 'Slug', 'refuge_region_id' => 'Περιοχή', 'mountain' => 'Βουνό', 'location' => 'Τοποθεσία',
            'elevation_m' => 'Υψόμετρο', 'beds_raw' => 'Κλίνες', 'status' => 'Κατάσταση', 'notes' => 'Σημειώσεις', 'contact_info' => 'Επικοινωνία',
            'latitude' => 'Latitude', 'longitude' => 'Longitude', 'title_en' => 'Τίτλος (EN)',
        ][$field] ?? $field;
    }

    /** Region id → name for preview display. */
    public static function regionNames(): Collection
    {
        return RefugeRegion::query()->pluck('name', 'id');
    }
}
