<?php

namespace App\Console\Commands;

use App\Legacy\WordPressImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('altaroam:import-legacy {--no-files : Skip copying uploads and fetching GPX files}')]
#[Description('Import (or re-import) the WordPress site from the legacy database connection')]
class ImportLegacy extends Command
{
    public function handle(): int
    {
        $importer = new WordPressImporter(fn (string $line) => $this->line($line));
        $importer->run(! $this->option('no-files'));

        $this->newLine();
        $this->table(['table', 'rows'], collect($importer->counts)->map(fn ($n, $t) => [$t, $n])->values());

        return self::SUCCESS;
    }
}
