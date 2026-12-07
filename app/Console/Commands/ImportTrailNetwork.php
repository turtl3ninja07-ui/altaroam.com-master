<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Imports\ImportException;
use App\Services\Imports\TrailNetworkImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('altaroam:import-trail-network
    {organization : Organization id, slug or exact title}
    {path : Folder with .gpx/.zip files, a .zip, or a single .gpx}
    {--manifest= : CSV or JSON manifest (file, title, description, difficulty, network, ref, official_source_url, trail_status, title_en)}
    {--ai : Also write the Greek route text with the AI route writer (needs an AI key)}
    {--no-geo : Skip the OpenStreetMap lookups (Nominatim/Overpass)}
    {--trail-status=unknown : Default trail_status when the manifest has none}
    {--source-url= : Default official source URL}
    {--user= : User id or email recorded as the importer and route author}
    {--dry-run : Validate and check duplicates only; writes nothing}')]
#[Description('Import an official trail network (many GPX files) as draft official routes managed by an organization')]
class ImportTrailNetwork extends Command
{
    public function handle(TrailNetworkImporter $importer, AiClient $ai): int
    {
        $org = $this->organization((string) $this->argument('organization'));
        if (! $org) {
            $this->error('Organization not found: '.$this->argument('organization'));

            return self::FAILURE;
        }
        $sources = $this->sources((string) $this->argument('path'));
        if (! $sources) {
            $this->error('No .gpx or .zip files found at '.$this->argument('path'));

            return self::FAILURE;
        }
        $status = (string) $this->option('trail-status');
        if (! in_array($status, TrailNetworkImporter::TRAIL_STATUSES, true)) {
            $this->error('--trail-status must be one of: '.implode(', ', TrailNetworkImporter::TRAIL_STATUSES));

            return self::FAILURE;
        }

        $manifest = [];
        if ($path = $this->option('manifest')) {
            if (! is_file($path)) {
                $this->error("Manifest not found: {$path}");

                return self::FAILURE;
            }
            try {
                $manifest = $importer->parseManifest((string) file_get_contents($path), basename($path));
            } catch (ImportException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->line('Manifest rows: '.count($manifest));
        }

        $useAi = (bool) $this->option('ai');
        if ($useAi && ! $ai->isConfigured()) {
            $this->warn('No AI key configured (OPENAI_API_KEY / GEMINI_API_KEY): continuing without AI text.');
            $useAi = false;
        }
        $user = $this->user();
        $this->info("Organization: #{$org->id} {$org->title}");

        if ($this->option('dry-run')) {
            return $this->dryRun($importer, $sources, $manifest);
        }

        $batch = (string) Str::uuid();
        $staged = $importer->stage($batch, $sources);
        $log = $importer->createLog($batch, $org, $user?->id, $staged, [
            'ai' => $useAi,
            'geo' => ! $this->option('no-geo'),
            'trail_status' => $status,
            'official_source_url' => $this->option('source-url'),
            'manifest' => $manifest,
        ], 'cli', basename((string) $this->argument('path')));
        foreach ($staged['errors'] as $error) {
            $this->line("  <fg=red>failed</>   {$error['file']}: {$error['reason']}");
        }

        $importer->run($log, function (array $r) {
            $tone = ['created' => 'green', 'skipped' => 'yellow'][$r['status']] ?? 'red';
            $detail = $r['status'] === 'created' ? "#{$r['route_id']} {$r['title']}" : ($r['reason'] ?? '');
            $this->line(sprintf('  <fg=%s>%-8s</> %s: %s', $tone, $r['status'], $r['file'], $detail));
        });
        $log->refresh();
        $this->newLine();
        $this->info("Batch {$log->batch} ({$log->status}): {$log->created_count} created, {$log->skipped_count} duplicates skipped, {$log->failed_count} failed.");
        if ($log->error) {
            $this->error($log->error);
        }

        return $log->status === 'done' ? self::SUCCESS : self::FAILURE;
    }

    private function dryRun(TrailNetworkImporter $importer, array $sources, array $manifest): int
    {
        $this->comment('Dry run: nothing will be written.');
        $rows = [];
        $hashes = [];
        $errors = $importer->read($sources, function (string $name, string $body) use ($importer, $manifest, &$rows, &$hashes) {
            $sha = hash('sha256', $body);
            if (isset($hashes[$sha])) {
                $rows[] = [$name, 'skipped', "Ίδιο GPX με το {$hashes[$sha]} στην παρτίδα."];

                return;
            }
            $hashes[$sha] = $name;
            $r = $importer->importOne($name, $body, $manifest[TrailNetworkImporter::manifestKey($name)] ?? [], null, null, dryRun: true);
            $rows[] = [$r['file'], $r['status'], $r['status'] === 'would_create' ? ($r['title'] ?? '').' · '.($r['distance_km'] ?? '?').' km' : ($r['reason'] ?? '')];
        });
        foreach ($errors as $e) {
            $rows[] = [$e['file'], 'failed', $e['reason']];
        }
        $this->table(['File', 'Result', 'Detail'], $rows);
        $counts = collect($rows)->countBy(fn ($r) => $r[1]);
        $this->info(sprintf('Would create %d, skip %d duplicates, %d failed.', $counts['would_create'] ?? 0, $counts['skipped'] ?? 0, $counts['failed'] ?? 0));

        return self::SUCCESS;
    }

    private function organization(string $value): ?Organization
    {
        return ctype_digit($value) ? Organization::find((int) $value)
            : (Organization::where('slug', $value)->first() ?? Organization::where('title', $value)->first());
    }

    private function user(): ?User
    {
        $value = (string) $this->option('user');
        if ($value === '') {
            return null;
        }

        return ctype_digit($value) ? User::find((int) $value) : User::where('email', $value)->first();
    }

    /** @return list<array{name: string, path: string}> */
    private function sources(string $path): array
    {
        if (is_file($path)) {
            return [['name' => basename($path), 'path' => $path]];
        }
        if (! is_dir($path)) {
            return [];
        }

        return collect(File::allFiles($path))
            ->filter(fn ($f) => in_array(strtolower($f->getExtension()), ['gpx', 'zip'], true) && ! str_starts_with($f->getFilename(), '.'))
            ->sortBy(fn ($f) => $f->getRelativePathname())
            ->map(fn ($f) => ['name' => $f->getFilename(), 'path' => $f->getPathname()])
            ->values()->all();
    }
}
