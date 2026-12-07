<?php

namespace App\Console\Commands;

use App\Services\Imports\ImportException;
use App\Services\Imports\RefugeCsv as RefugeCsvService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:refuges-csv
    {action : export or import}
    {file : CSV file to write (export) or read (import)}
    {--clear : Import: empty cells clear existing values}
    {--create-regions : Import: create refuge regions that do not exist}
    {--dry-run : Import: show the diff only; export: print the row count only}')]
#[Description('Export all refuges to CSV (UTF-8 with BOM) or import a refuge CSV (matched on id, slug, title)')]
class RefugesCsv extends Command
{
    public function handle(RefugeCsvService $csv): int
    {
        $file = (string) $this->argument('file');

        return match ($this->argument('action')) {
            'export' => $this->export($csv, $file),
            'import' => $this->import($csv, $file),
            default => $this->invalid(),
        };
    }

    private function export(RefugeCsvService $csv, string $file): int
    {
        $body = $csv->export();
        $rows = max(0, substr_count($body, "\n") - 1);
        if ($this->option('dry-run')) {
            $this->info("Dry run: would write {$rows} refuges to {$file}.");

            return self::SUCCESS;
        }
        if (file_put_contents($file, $body) === false) {
            $this->error("Cannot write {$file}");

            return self::FAILURE;
        }
        $this->info("Wrote {$rows} refuges to {$file}.");

        return self::SUCCESS;
    }

    private function import(RefugeCsvService $csv, string $file): int
    {
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }
        $body = (string) file_get_contents($file);
        try {
            $preview = $csv->preview($body, (bool) $this->option('clear'), (bool) $this->option('create-regions'));
        } catch (ImportException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($preview['rows'] as $row) {
            if ($row['action'] === 'unchanged') {
                continue;
            }
            $detail = $row['errors'] ? implode(' ', $row['errors'])
                : collect($row['changes'])->map(fn ($c, $f) => $f.': '.($c['old'] ?? '∅').' → '.($c['new'] ?? '∅'))->implode('; ');
            $rows[] = [$row['line'], $row['action'], $row['refuge_id'] ? '#'.$row['refuge_id'].' '.$row['title'] : $row['title'], mb_strimwidth($detail, 0, 140, '…')];
        }
        if ($rows) {
            $this->table(['Line', 'Action', 'Refuge', 'Changes / errors'], $rows);
        }
        $c = $preview['counts'];
        $this->line("New: {$c['new']}, changed: {$c['changed']}, unchanged: {$c['unchanged']}, errors: {$c['errors']}");

        if ($this->option('dry-run')) {
            $this->comment('Dry run: nothing written.');

            return self::SUCCESS;
        }
        $log = $csv->apply($body, (bool) $this->option('clear'), (bool) $this->option('create-regions'), null, basename($file), 'cli');
        $this->info("Applied: {$log->created_count} created, {$log->updated_count} updated (import log #{$log->id}).");

        return self::SUCCESS;
    }

    private function invalid(): int
    {
        $this->error('Action must be "export" or "import".');

        return self::FAILURE;
    }
}
