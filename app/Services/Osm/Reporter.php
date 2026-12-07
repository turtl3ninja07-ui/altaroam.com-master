<?php

namespace App\Services\Osm;

use Closure;

/**
 * Progress + log sink for pipeline tasks. The console command plugs in a progress
 * bar; queued jobs just collect the lines for the run history.
 */
class Reporter
{
    /** @var list<string> */
    public array $lines = [];

    private ?Closure $onLine;

    private ?Closure $onProgress;

    /**
     * @param  Closure(string $level, string $message): void|null  $onLine
     * @param  Closure(string $event, int $value, ?string $label): void|null  $onProgress  event = start|advance|finish
     */
    public function __construct(?Closure $onLine = null, ?Closure $onProgress = null)
    {
        $this->onLine = $onLine;
        $this->onProgress = $onProgress;
    }

    public function info(string $message): void
    {
        $this->line('info', $message);
    }

    public function warn(string $message): void
    {
        $this->line('warn', $message);
    }

    public function line(string $level, string $message): void
    {
        $this->lines[] = '['.now()->format('H:i:s').'] '.($level === 'info' ? '' : strtoupper($level).' ').$message;
        if (count($this->lines) > 500) {
            array_splice($this->lines, 0, count($this->lines) - 500);
        }
        if ($this->onLine) {
            ($this->onLine)($level, $message);
        }
    }

    public function start(int $total, ?string $label = null): void
    {
        $this->onProgress && ($this->onProgress)('start', $total, $label);
    }

    public function advance(int $step = 1): void
    {
        $this->onProgress && ($this->onProgress)('advance', $step, null);
    }

    public function finish(): void
    {
        $this->onProgress && ($this->onProgress)('finish', 0, null);
    }
}
