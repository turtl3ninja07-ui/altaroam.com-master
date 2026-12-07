<?php

namespace App\Console\Commands;

use App\Services\Translations\TranslationPorter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:translations-export
    {locale=en : Target locale}
    {file? : JSON file to write (defaults to stdout)}
    {--missing-only : Only fields that have no translation yet}
    {--status=published : Content status to export (use "all" for every status)}')]
#[Description('Export translatable content (Greek source + translation) to a portable JSON file')]
class TranslationsExport extends Command
{
    public function handle(TranslationPorter $porter): int
    {
        $locale = (string) $this->argument('locale');
        $rows = $porter->export($locale, (bool) $this->option('missing-only'), (string) $this->option('status'));
        $json = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";

        $file = $this->argument('file');
        if ($file === null) {
            $this->output->write($json);

            return self::SUCCESS;
        }
        if (@file_put_contents((string) $file, $json) === false) {
            $this->error("Cannot write {$file}");

            return self::FAILURE;
        }

        $fields = array_sum(array_map(fn ($r) => count($r['fields']), $rows));
        $this->info('Wrote '.count($rows)." items ({$fields} fields) to {$file}.");
        foreach (array_count_values(array_column($rows, 'type')) as $type => $count) {
            $this->line("  {$type}: {$count}");
        }

        return self::SUCCESS;
    }
}
