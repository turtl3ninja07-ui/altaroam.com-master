<?php

namespace App\Console\Commands;

use App\Services\Translations\TranslationPorter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:translations-import
    {file : JSON file produced by altaroam:translations-export}
    {--locale=en : Target locale}
    {--dry-run : Report what would change without writing}
    {--overwrite : Replace existing translations}
    {--force : Apply even when the Greek source changed since the export}')]
#[Description('Import translations from a portable JSON file (matched on type + id)')]
class TranslationsImport extends Command
{
    public function handle(TranslationPorter $porter): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }
        $rows = json_decode((string) file_get_contents($file), true);
        if (! is_array($rows) || ! array_is_list($rows)) {
            $this->error('Invalid file: expected a JSON array of items.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $r = $porter->import($rows, (string) $this->option('locale'), $dry, (bool) $this->option('overwrite'), (bool) $this->option('force'));

        $this->info(($dry ? 'Dry run: would apply ' : 'Applied ')."{$r['applied']} fields on {$r['items']} items.");
        foreach ($r['per_type'] as $type => $count) {
            $this->line("  {$type}: {$count}");
        }
        $this->line("Already identical: {$r['unchanged']} · kept existing (use --overwrite): {$r['existing']}");
        foreach (['source_changed' => 'Skipped, Greek source changed since export (use --force)', 'unknown' => 'Skipped, id not found', 'invalid' => 'Skipped, invalid', 'errors' => 'Failed'] as $key => $title) {
            if ($r[$key] !== []) {
                $this->warn("{$title}: ".count($r[$key]));
                foreach ($r[$key] as $item) {
                    $this->line("  - {$item}");
                }
            }
        }

        return self::SUCCESS;
    }
}
