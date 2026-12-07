<?php

namespace App\Services\Imports;

use App\Admin\Support\Greeklish;
use App\Mobile\GpxValidator;
use App\Models\Activity;
use App\Models\ImportLog;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Services\Ai\AiClient;
use App\Services\TrailIntelligence\DifficultyEngine;
use App\Services\TrailIntelligence\GpxParser as IntelligenceParser;
use App\Services\TrailIntelligence\RouteBuilder;
use App\Services\TrailIntelligence\TrailIntelligence;
use App\Support\Dashboard\GpxParser;
use App\Support\Dashboard\RouteForm;
use App\Support\Dashboard\Uploads;
use DOMDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Bulk import of an official trail network: many GPX files (and/or zips) +
 * an optional CSV/JSON manifest → draft "official" routes managed by one
 * EcoSystem organization. Used by the admin screen, the queued job and the
 * altaroam:import-trail-network command.
 *
 * Files are staged on the `local` disk under imports/{batch}/ so a queue
 * worker can read them; the staging folder is removed when the run ends.
 */
class TrailNetworkImporter
{
    public const MAX_FILE_BYTES = GpxValidator::MAX_BYTES;

    public const MAX_FILES = 300;

    /** Batches up to this many files (without AI) run inline; larger ones go to the queue. */
    public const INLINE_LIMIT = 3;

    public const DUPLICATE_RADIUS_M = 100;

    public const DUPLICATE_LENGTH_RATIO = 0.05;

    public const TRAIL_STATUSES = ['unknown', 'open', 'partially_open', 'closed', 'seasonal', 'development'];

    /** Manifest header aliases → canonical keys. */
    private const MANIFEST_KEYS = [
        'file' => ['file', 'filename', 'file_name', 'gpx', 'αρχείο', 'αρχειο'],
        'title' => ['title', 'name', 'τίτλος', 'τιτλος', 'όνομα'],
        'title_en' => ['title_en', 'english_title', 'en_title'],
        'description' => ['description', 'desc', 'περιγραφή', 'περιγραφη'],
        'difficulty' => ['difficulty', 'δυσκολία', 'δυσκολια'],
        'network' => ['network', 'δίκτυο', 'δικτυο'],
        'ref' => ['ref', 'code', 'κωδικός', 'κωδικος'],
        'official_source_url' => ['official_source_url', 'source_url', 'url', 'source'],
        'trail_status' => ['trail_status', 'status', 'κατάσταση'],
    ];

    public function __construct(
        private readonly RouteBuilder $builder,
        private readonly IntelligenceParser $intelligenceParser,
        private readonly TrailIntelligence $intelligence,
        private readonly AiClient $ai,
    ) {}

    // ---------------------------------------------------------------- staging

    /**
     * Copies the sources (GPX files and zips) into imports/{batch}/ on the local disk.
     *
     * @param  list<array{name: string, path: string}>  $sources  absolute paths + original names
     * @return array{files: list<array{name: string, path: string}>, errors: list<array{file: string, status: string, reason: string}>}
     */
    public function stage(string $batch, array $sources): array
    {
        $disk = Storage::disk('local');
        $dir = "imports/{$batch}";
        $files = [];
        $errors = $this->read($sources, function (string $name, string $body) use (&$files, $disk, $dir) {
            $stored = sprintf('%s/%04d-%s.gpx', $dir, count($files) + 1, Str::limit(Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'track', 80, ''));
            $disk->put($stored, $body);
            $files[] = ['name' => $name, 'path' => $stored];
        });

        return ['files' => $files, 'errors' => $errors];
    }

    /**
     * Reads GPX bodies from plain files and zips without writing anything.
     * $onFile receives a unique display name and the body of each GPX.
     *
     * @param  list<array{name: string, path: string}>  $sources
     * @param  callable(string, string): void  $onFile
     * @return list<array{file: string, status: string, reason: string}> files rejected before parsing
     */
    public function read(array $sources, callable $onFile): array
    {
        $errors = [];
        $count = 0;
        $used = [];
        $add = function (string $name, string $body) use (&$errors, &$count, &$used, $onFile) {
            $name = $this->safeName($name);
            if (strlen($body) > self::MAX_FILE_BYTES) {
                $errors[] = ['file' => $name, 'status' => 'failed', 'reason' => 'Το αρχείο ξεπερνά τα 8 MB.'];

                return;
            }
            if ($count >= self::MAX_FILES) {
                $errors[] = ['file' => $name, 'status' => 'failed', 'reason' => 'Υπέρβαση ορίου '.self::MAX_FILES.' αρχείων ανά παρτίδα.'];

                return;
            }
            $key = mb_strtolower($name);
            $used[$key] = ($used[$key] ?? 0) + 1;
            $label = $used[$key] > 1 ? pathinfo($name, PATHINFO_FILENAME)." ({$used[$key]}).gpx" : $name;
            $count++;
            $onFile($label, $body);
        };

        foreach ($sources as $source) {
            $name = $this->safeName((string) $source['name']);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext === 'zip') {
                $this->expandZip((string) $source['path'], $name, $add, $errors);
            } elseif ($ext === 'gpx') {
                $size = @filesize((string) $source['path']);
                if ($size === false || $size > self::MAX_FILE_BYTES) {
                    $errors[] = ['file' => $name, 'status' => 'failed', 'reason' => $size === false ? 'Το αρχείο δεν διαβάστηκε.' : 'Το αρχείο ξεπερνά τα 8 MB.'];

                    continue;
                }
                $add($name, (string) file_get_contents((string) $source['path']));
            } else {
                $errors[] = ['file' => $name, 'status' => 'failed', 'reason' => 'Επιτρέπονται μόνο αρχεία .gpx ή .zip.'];
            }
        }

        return $errors;
    }

    /** @param  callable(string, string): void  $add */
    private function expandZip(string $path, string $zipName, callable $add, array &$errors): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $errors[] = ['file' => $zipName, 'status' => 'failed', 'reason' => 'Το zip δεν ανοίγει.'];

            return;
        }
        try {
            $found = 0;
            for ($i = 0; $i < min($zip->numFiles, self::MAX_FILES * 2); $i++) {
                $stat = $zip->statIndex($i);
                $entry = (string) ($stat['name'] ?? '');
                $base = basename(str_replace('\\', '/', $entry));
                // Only top-level-ish .gpx entries; never trust paths, skip macOS resource forks and hidden files
                if ($entry === '' || str_ends_with($entry, '/') || str_contains($entry, '__MACOSX') || str_starts_with($base, '.')
                    || strtolower(pathinfo($base, PATHINFO_EXTENSION)) !== 'gpx') {
                    continue;
                }
                $found++;
                if (($stat['size'] ?? 0) > self::MAX_FILE_BYTES) {
                    $errors[] = ['file' => $base, 'status' => 'failed', 'reason' => 'Το αρχείο ξεπερνά τα 8 MB.'];

                    continue;
                }
                $stream = $zip->getStream($entry);
                $body = $stream ? (string) stream_get_contents($stream, self::MAX_FILE_BYTES + 1) : '';
                if ($stream) {
                    fclose($stream);
                }
                $add($base, $body);
            }
            if ($found === 0) {
                $errors[] = ['file' => $zipName, 'status' => 'failed', 'reason' => 'Το zip δεν περιέχει αρχεία .gpx.'];
            }
        } finally {
            $zip->close();
        }
    }

    private function safeName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1f]/', '', $name) ?? '';

        return Str::limit($name !== '' ? $name : 'track.gpx', 190, '');
    }

    // --------------------------------------------------------------- manifest

    /**
     * CSV (comma or semicolon, optional BOM, header row) or JSON (list of
     * objects, or an object keyed by file name) → rows keyed by normalized file stem.
     *
     * @return array<string, array<string, string>>
     */
    public function parseManifest(string $body, string $name): array
    {
        $body = preg_replace('/^\xEF\xBB\xBF/', '', $body) ?? $body;
        $rows = [];
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'json' || in_array(ltrim($body)[0] ?? '', ['[', '{'], true)) {
            $json = json_decode($body, true);
            if (! is_array($json)) {
                throw new ImportException('Το manifest JSON δεν είναι έγκυρο.');
            }
            foreach ($json as $key => $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (is_string($key) && ! isset($row['file'])) {
                    $row['file'] = $key;
                }
                $rows[] = $row;
            }
        } else {
            $rows = Csv::rows($body);
        }

        $out = [];
        foreach ($rows as $row) {
            $canonical = [];
            foreach ($row as $header => $value) {
                $header = mb_strtolower(trim((string) $header));
                foreach (self::MANIFEST_KEYS as $key => $aliases) {
                    if (in_array($header, $aliases, true) && ! isset($canonical[$key])) {
                        $canonical[$key] = is_scalar($value) ? trim((string) $value) : '';
                    }
                }
            }
            if (($canonical['file'] ?? '') !== '') {
                $out[self::manifestKey($canonical['file'])] = $canonical;
            }
        }
        if (! $out) {
            throw new ImportException('Το manifest δεν έχει γραμμές με στήλη "file".');
        }

        return $out;
    }

    public static function manifestKey(string $file): string
    {
        $base = basename(str_replace('\\', '/', $file));
        $base = preg_replace('/ \(\d+\)(?=\.gpx$)/i', '', $base) ?? $base;

        return mb_strtolower(preg_replace('/\.gpx$/i', '', trim($base)) ?? $base);
    }

    // -------------------------------------------------------------------- run

    /**
     * Creates the import log for staged files. Options: ai, geo, trail_status, manifest.
     */
    public function createLog(string $batch, Organization $org, ?int $userId, array $staged, array $options, string $origin = 'admin', ?string $fileName = null): ImportLog
    {
        $errors = $staged['errors'];

        return ImportLog::create([
            'type' => ImportLog::TYPE_TRAIL_NETWORK,
            'batch' => $batch,
            'user_id' => $userId,
            'organization_id' => $org->id,
            'origin' => $origin,
            'status' => 'pending',
            'file_name' => $fileName,
            'total' => count($staged['files']) + count($errors),
            'processed' => count($errors),
            'failed_count' => count($errors),
            'options' => $options + ['files' => $staged['files']],
            'results' => $errors,
        ]);
    }

    public function shouldQueue(ImportLog $log): bool
    {
        return count((array) ($log->options['files'] ?? [])) > self::INLINE_LIMIT || ! empty($log->options['ai']);
    }

    /** Processes every staged file not processed yet (resumable), then cleans up the staging folder. */
    public function run(ImportLog $log, ?callable $onProgress = null): ImportLog
    {
        @set_time_limit(0);
        $log->forceFill(['status' => 'running', 'started_at' => $log->started_at ?? now()])->save();
        $org = Organization::find($log->organization_id);
        $options = (array) $log->options;
        $files = (array) ($options['files'] ?? []);
        $manifest = (array) ($options['manifest'] ?? []);
        $done = collect((array) $log->results)->pluck('file')->flip();
        $previousOsm = config('services.ai.osm_enabled');
        if (empty($options['geo'])) {
            config(['services.ai.osm_enabled' => false]);
        }

        try {
            if (! $org) {
                throw new ImportException('Ο φορέας της εισαγωγής δεν υπάρχει πια.');
            }
            foreach ($files as $entry) {
                if ($done->has($entry['name'])) {
                    continue;
                }
                $body = (string) Storage::disk('local')->get($entry['path']);
                try {
                    $result = $this->importOne($entry['name'], $body, $manifest[self::manifestKey($entry['name'])] ?? [], $org, $log);
                } catch (Throwable $e) {
                    report($e);
                    $result = ['file' => $entry['name'], 'status' => 'failed', 'reason' => 'Σφάλμα: '.Str::limit($e->getMessage(), 200)];
                }
                $this->record($log, $result);
                if ($onProgress) {
                    $onProgress($result, $log);
                }
            }
            $log->forceFill(['status' => 'done', 'finished_at' => now()])->save();
        } catch (Throwable $e) {
            $log->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 1000), 'finished_at' => now()])->save();
            if (! $e instanceof ImportException) {
                throw $e;
            }
        } finally {
            config(['services.ai.osm_enabled' => $previousOsm]);
            if ($log->isFinished()) {
                Storage::disk('local')->deleteDirectory('imports/'.$log->batch);
            }
        }

        return $log;
    }

    private function record(ImportLog $log, array $result): void
    {
        $results = (array) $log->results;
        $results[] = $result;
        $counter = match ($result['status']) {
            'created' => 'created_count',
            'skipped' => 'skipped_count',
            default => 'failed_count',
        };
        $log->forceFill(['results' => $results, 'processed' => $log->processed + 1, $counter => $log->{$counter} + 1])->save();
    }

    /**
     * Validate → duplicate check → (unless dry run) analyse, create the draft route.
     *
     * @return array{file: string, status: string, reason?: string, route_id?: int, title?: string, distance_km?: float, suggestions?: array}
     */
    public function importOne(string $name, string $body, array $row, ?Organization $org, ?ImportLog $log, bool $dryRun = false): array
    {
        $result = ['file' => $name];
        if (strlen($body) > self::MAX_FILE_BYTES) {
            return $result + ['status' => 'failed', 'reason' => 'Το αρχείο ξεπερνά τα 8 MB.'];
        }
        if (! GpxValidator::validXml($body)) {
            return $result + ['status' => 'failed', 'reason' => 'Μη έγκυρο GPX (απαιτείται GPX 1.0/1.1 με creator, ≥ 2 σημεία, χωρίς DOCTYPE).'];
        }
        $stats = GpxParser::parse($body);
        if ($stats === null) {
            return $result + ['status' => 'failed', 'reason' => 'Δεν βρέθηκαν σημεία διαδρομής.'];
        }
        $sha = hash('sha256', $body);
        $result['distance_km'] = $stats['distance_km'];

        if ($duplicate = $this->findDuplicate($sha, $stats)) {
            return $result + ['status' => 'skipped', 'reason' => $duplicate['reason'], 'route_id' => $duplicate['route']->id, 'title' => $duplicate['route']->title];
        }

        $gpxName = $this->gpxName($body);
        if ($dryRun) {
            return $result + ['status' => 'would_create', 'title' => ($row['title'] ?? '') ?: ($gpxName ?: $this->humanize($name))];
        }

        $options = (array) ($log?->options ?? []);
        $warnings = [];
        $sourceUrl = $this->url($row['official_source_url'] ?? '') ?? $this->url($options['official_source_url'] ?? '');
        $wantAi = ! empty($options['ai']) && $this->ai->isConfigured();
        $fields = [];
        $analysis = [];
        $geo = [];
        $ti = [];
        $token = null;
        $userId = (int) ($log?->user_id ?? 0);

        try {
            if (! empty($options['geo']) || $wantAi) {
                $r = $this->builder->analyze($body, 'hiking', $wantAi ? $sourceUrl : null, $userId, Str::finish($name, '.gpx'));
                [$fields, $analysis, $geo, $token] = [$r['fields'], $r['analysis'], $r['geo'], $r['token']];
                $ti = $r['stats'];
                $warnings = array_merge($warnings, (array) $r['warnings']);
            } else {
                $tiStats = $this->intelligenceParser->parse($body);
                $analysis = $this->intelligence->analyze($tiStats, [], [], 'hiking', []);
                $difficulty = (string) ($analysis['difficulty']['difficulty'] ?? '');
                $fields = [
                    'duration' => (string) ($analysis['time']['duration'] ?? ''),
                    'difficulty' => $difficulty,
                    'difficulty_key' => DifficultyEngine::key($difficulty),
                    'season' => (string) ($analysis['season']['season'] ?? ''),
                    'route_type' => (string) ($analysis['route_type'] ?? ''),
                    'suitable_for' => (string) ($analysis['suitable_for'] ?? 'Πεζοπορία'),
                    'location' => '',
                ];
                $ti = ['descent_m' => $tiStats['descent_m'] ?? null, 'max_elevation_m' => $tiStats['max_elevation_m'] ?? null];
            }
        } catch (Throwable $e) {
            $warnings[] = 'Trail Intelligence: '.Str::limit($e->getMessage(), 160);
        }

        $aiFields = [];
        if ($wantAi && $token) {
            try {
                $aiFields = $this->builder->generate($token, $userId)['fields'] ?? [];
            } catch (Throwable $e) {
                $warnings[] = 'AI: '.Str::limit($e->getMessage(), 160);
            }
        }

        $region = $this->suggestRegion($geo);
        $landmarks = array_values(array_slice(array_unique(array_filter(array_map(
            fn ($p) => is_array($p) ? (string) ($p['name'] ?? '') : '',
            (array) ($analysis['poi_intelligence']['top_pois'] ?? [])
        ))), 0, 8));
        $suggestedDifficulty = in_array($fields['difficulty_key'] ?? null, ['easy', 'moderate', 'hard'], true) ? $fields['difficulty_key'] : null;
        $difficulty = self::difficulty($row['difficulty'] ?? '') ?? $suggestedDifficulty;
        $title = ($row['title'] ?? '') ?: (($aiFields['route_title'] ?? '') ?: ($gpxName ?: (((string) ($analysis['title']['title'] ?? '')) ?: $this->humanize($name))));
        $title = Str::limit($title, 250, '');
        $description = ($row['description'] ?? '') ?: ($aiFields['route_description'] ?? null);
        $overview = ($aiFields['overview'] ?? '') ?: (($row['description'] ?? '') !== '' ? Str::limit(strip_tags($row['description']), 300) : null);
        $trailStatus = in_array($row['trail_status'] ?? null, self::TRAIL_STATUSES, true) ? $row['trail_status']
            : (in_array($options['trail_status'] ?? null, self::TRAIL_STATUSES, true) ? $options['trail_status'] : 'unknown');
        $location = ($aiFields['location'] ?? '') ?: (($fields['location'] ?? '') ?: ($geo['location'] ?? null));

        $route = DB::transaction(function () use ($log, $org, $title, $difficulty, $fields, $aiFields, $ti, $description, $overview, $trailStatus, $sourceUrl, $location, $row, $name, $sha, $region, $suggestedDifficulty, $landmarks, $analysis, $warnings) {
            $route = Route::create([
                'user_id' => $log?->user_id,
                'title' => $title,
                'slug' => Greeklish::unique($title, 'routes'),
                'status' => 'draft',
                'location' => $location ? Str::limit($location, 250, '') : null,
                'difficulty' => $difficulty,
                'difficulty_raw' => ($fields['difficulty'] ?? '') ?: null,
                'duration_raw' => ($fields['duration'] ?? '') ?: null,
                'descent_m' => is_numeric($ti['descent_m'] ?? null) ? (int) $ti['descent_m'] : null,
                'max_altitude_m' => is_numeric($ti['max_elevation_m'] ?? null) ? (int) $ti['max_elevation_m'] : null,
                'season' => (($aiFields['season'] ?? '') ?: ($fields['season'] ?? '')) ?: null,
                'route_type' => ($fields['route_type'] ?? '') ?: null,
                'suitable_for' => ($fields['suitable_for'] ?? '') ?: null,
                'overview' => $overview,
                'description' => $description,
                'highlights' => ($aiFields['highlights'] ?? '') ?: null,
                'tips' => ($aiFields['tips'] ?? '') ?: null,
                'attention' => ($aiFields['attention'] ?? '') ?: null,
                'primary_activity' => 'hiking',
                'source' => 'official',
                'managed_by_organization_id' => $org?->id,
                'official_source_url' => $sourceUrl,
                'trail_status' => $trailStatus,
                'meta' => array_filter([
                    'import' => array_filter([
                        'source' => 'network-import',
                        'batch' => $log?->batch,
                        'file' => $name,
                        'sha256' => $sha,
                        'network' => ($row['network'] ?? '') ?: null,
                        'ref' => ($row['ref'] ?? '') ?: null,
                        'imported_at' => now()->toIso8601String(),
                        'ai' => $aiFields ? true : null,
                        'suggestions' => array_filter([
                            'region' => $region?->name,
                            'difficulty' => $suggestedDifficulty,
                            'difficulty_label' => ($fields['difficulty'] ?? '') ?: null,
                            'title' => ($analysis['title']['title'] ?? '') ?: null,
                            'landmarks' => $landmarks,
                        ]),
                        'warnings' => array_values(array_filter($warnings)),
                    ], fn ($v) => $v !== null && $v !== []),
                    'trail_intelligence' => $aiFields ? ['generated_at' => now()->toIso8601String(), 'needs_verification' => []] : null,
                ]),
            ]);
            if ($org) {
                $route->partners()->syncWithoutDetaching([$org->id => ['position' => 0]]);
            }
            if ($region) {
                $route->regions()->syncWithoutDetaching([$region->id]);
            }
            if ($activity = Activity::where('slug', 'hiking')->first()) {
                $route->activities()->syncWithoutDetaching([$activity->id]);
            }
            if (($row['title_en'] ?? '') !== '') {
                $route->setTranslation('en', 'title', $row['title_en']);
            }

            return $route;
        });

        $tmp = tempnam(sys_get_temp_dir(), 'argpx');
        try {
            file_put_contents($tmp, $body);
            $gpxStats = Uploads::storeGpx(new UploadedFile($tmp, Str::finish($name, '.gpx'), 'application/gpx+xml', null, true), $route);
            if ($gpxStats) {
                RouteForm::applyGpxStats($route, $gpxStats);
            }
        } finally {
            @unlink($tmp);
        }

        return $result + [
            'status' => 'created',
            'route_id' => $route->id,
            'title' => $route->title,
            'suggestions' => array_filter(['region' => $region?->name, 'difficulty' => $difficulty, 'landmarks' => $landmarks]),
            'reason' => $warnings ? implode(' ', $warnings) : null,
        ];
    }

    // ------------------------------------------------------------- duplicates

    /**
     * Same GPX (sha256) as an imported route, or same start and end within
     * 100 m and length within 5 %.
     *
     * @return array{route: Route, reason: string}|null
     */
    public function findDuplicate(string $sha, array $stats): ?array
    {
        $same = Route::query()->where('meta->import->sha256', $sha)->first();
        if ($same) {
            return ['route' => $same, 'reason' => "Ίδιο GPX με τη διαδρομή #{$same->id}."];
        }

        [$endLat, $endLng] = self::coords((string) $stats['end_point']) ?? [null, null];
        $lat = (float) $stats['start_lat'];
        $lng = (float) $stats['start_lng'];
        $dLat = self::DUPLICATE_RADIUS_M / 111_000 * 1.5;
        $dLng = $dLat / max(0.2, cos(deg2rad($lat)));
        $candidates = Route::query()
            ->whereBetween('start_lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('start_lng', [$lng - $dLng, $lng + $dLng])
            ->with('gpx')
            ->get(['id', 'title', 'start_lat', 'start_lng', 'end_point', 'distance_km']);

        foreach ($candidates as $route) {
            if (GpxParser::haversine($lat, $lng, (float) $route->start_lat, (float) $route->start_lng) * 1000 > self::DUPLICATE_RADIUS_M) {
                continue;
            }
            [$end, $length] = $this->geometry($route);
            if (! $end || $endLat === null || GpxParser::haversine($endLat, $endLng, $end[0], $end[1]) * 1000 > self::DUPLICATE_RADIUS_M) {
                continue;
            }
            $b = (float) $stats['distance_km'];
            if ($length !== null && max($length, $b) > 0 && abs($length - $b) / max($length, $b) <= self::DUPLICATE_LENGTH_RATIO) {
                return ['route' => $route, 'reason' => "Ίδια αφετηρία/τερματισμός και μήκος με τη διαδρομή #{$route->id}."];
            }
        }

        return null;
    }

    /** @var array<int, array{0: ?array, 1: ?float}> */
    private array $geometryCache = [];

    /**
     * End coordinates + length of an existing route: from its stored GPX when
     * there is one (editorial end_point/distance are often free text or rounded),
     * else from end_point "lat, lng" and distance_km.
     *
     * @return array{0: array{0: float, 1: float}|null, 1: float|null}
     */
    private function geometry(Route $route): array
    {
        if (isset($this->geometryCache[$route->id])) {
            return $this->geometryCache[$route->id];
        }
        $geometry = [self::coords((string) $route->end_point), $route->distance_km !== null ? (float) $route->distance_km : null];
        try {
            $xml = $route->gpx?->contents();
            if ($xml && ($s = GpxParser::parse($xml, trusted: true)) && ($end = self::coords($s['end_point']))) {
                $geometry = [$end, (float) $s['distance_km']];
            }
        } catch (Throwable) {
            // keep the column-based geometry
        }

        return $this->geometryCache[$route->id] = $geometry;
    }

    /** @return array{0: float, 1: float}|null */
    private static function coords(string $value): ?array
    {
        if (preg_match('/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/', $value, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        return null;
    }

    // ---------------------------------------------------------------- helpers

    /** Manifest difficulty (English key, Greek label, 1–3) → easy|moderate|hard. */
    public static function difficulty(string $value): ?string
    {
        $v = Str::lower(trim($value));
        if ($v === '') {
            return null;
        }

        return match (true) {
            in_array($v, ['easy', '1'], true), str_starts_with($v, 'εύκολ'), str_starts_with($v, 'ευκολ') => 'easy',
            in_array($v, ['moderate', 'medium', 'intermediate', '2'], true), str_starts_with($v, 'μέτρι'), str_starts_with($v, 'μετρι') => 'moderate',
            in_array($v, ['hard', 'difficult', 'demanding', '3'], true), str_starts_with($v, 'δύσκολ'), str_starts_with($v, 'δυσκολ'), str_starts_with($v, 'απαιτητ') => 'hard',
            default => null,
        };
    }

    /** Matches the Nominatim region / regional unit against the route regions by word stems. */
    public function suggestRegion(array $geo): ?RouteRegion
    {
        $haystack = implode(' ', array_filter([(string) ($geo['region'] ?? ''), (string) ($geo['regional_unit'] ?? ''), (string) ($geo['municipality'] ?? '')]));
        if (trim($haystack) === '') {
            return null;
        }
        $words = explode('-', Greeklish::slug($haystack));
        $best = null;
        $bestScore = 0;
        foreach (RouteRegion::query()->get(['id', 'name', 'slug', 'parent_id']) as $region) {
            $stems = array_filter(explode('-', Greeklish::slug($region->name)), fn ($w) => strlen($w) >= 3);
            if (! $stems) {
                continue;
            }
            foreach ($stems as $stem) {
                $stem = substr($stem, 0, max(3, min(5, strlen($stem) - 2)));
                if (! collect($words)->contains(fn ($w) => str_starts_with($w, $stem))) {
                    continue 2;
                }
            }
            $score = count($stems) * 10 + ($region->parent_id ? 5 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$region, $score];
            }
        }

        return $best;
    }

    private function gpxName(string $body): ?string
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $doc = new DOMDocument;
            if (! @$doc->loadXML($body, LIBXML_NONET)) {
                return null;
            }
            foreach (['trk', 'rte', 'metadata'] as $parent) {
                foreach ($doc->getElementsByTagNameNS('*', $parent) as $node) {
                    foreach ($node->childNodes as $child) {
                        if ($child->localName === 'name' && ($name = trim($child->textContent)) !== '') {
                            return Str::limit(strip_tags($name), 250, '');
                        }
                    }
                }
            }

            return null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function humanize(string $file): string
    {
        $stem = preg_replace('/\.gpx$/i', '', $file) ?? $file;

        return Str::ucfirst(trim(preg_replace('/[_\-]+/', ' ', $stem) ?? $stem)) ?: 'Διαδρομή';
    }

    private function url(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' && filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value) ? Str::limit($value, 500, '') : null;
    }
}
