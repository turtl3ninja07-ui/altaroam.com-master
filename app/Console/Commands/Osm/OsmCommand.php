<?php

namespace App\Console\Commands\Osm;

use App\Services\Osm\OsmPipeline;
use App\Services\Osm\Reporter;
use Illuminate\Console\Command;
use Symfony\Component\Console\Helper\ProgressBar;

/** Base for the altaroam:osm-* commands: runs the task synchronously with a progress bar. */
abstract class OsmCommand extends Command
{
    protected string $task;

    private ?ProgressBar $bar = null;

    /** Task options from the command's arguments / options. */
    protected function taskOptions(): array
    {
        return [];
    }

    public function handle(OsmPipeline $pipeline): int
    {
        $options = ['dry_run' => (bool) $this->option('dry-run')] + array_filter($this->taskOptions(), fn ($v) => $v !== null && $v !== '' && $v !== []);
        if ($options['dry_run']) {
            $this->components->warn('Dry run — nothing is written.');
        }

        $reporter = new Reporter(
            function (string $level, string $message) {
                if ($this->bar) {
                    $this->bar->clear();
                }
                match ($level) {
                    'warn' => $this->warn($message),
                    'error' => $this->error($message),
                    default => $this->output->isVerbose() || ! $this->bar ? $this->line($message) : null,
                };
                $this->bar?->display();
            },
            function (string $event, int $value, ?string $label) {
                if ($event === 'start') {
                    $label && $this->info($label);
                    $this->bar = $this->output->createProgressBar($value);
                    $this->bar->start();
                } elseif ($event === 'advance') {
                    $this->bar?->advance($value);
                } else {
                    $this->bar?->finish();
                    $this->bar = null;
                    $this->newLine();
                }
            },
        );

        $run = $pipeline->run($this->task, $options, $reporter);

        if ($run->status !== 'success') {
            $this->error('Failed: '.$run->error);

            return self::FAILURE;
        }
        $rows = [];
        foreach ((array) $run->stats as $key => $value) {
            $rows[] = [$key, is_array($value) ? $this->flat($value) : $value];
        }
        $this->table(['', 'Result'], $rows);
        $this->line('Data © OpenStreetMap contributors (ODbL). Run #'.$run->id.'.');

        return self::SUCCESS;
    }

    private function flat(array $value): string
    {
        if (array_is_list($value)) {
            return implode("\n", array_map('strval', $value)) ?: '—';
        }

        return implode("\n", array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($value), $value)) ?: '—';
    }
}
