<?php

namespace App\Services\TrailIntelligence\Activity;

interface ActivityProfile
{
    /** Internal engine key: hiking|mountaineering|mtb|trail_running. */
    public function key(): string;

    public function label(): string;

    /**
     * @return array<string, mixed> time, difficulty, suitable_for, fitness_level, technical_difficulty, equipment, …
     */
    public function analyze(array $stats, array $geo = [], array $pois = []): array;

    /**
     * @return array<int, string>
     */
    public function promptRules(): array;
}
