<?php

namespace App\Console\Commands\Osm;

class OsmTrails extends OsmCommand
{
    protected $signature = 'altaroam:osm-trails
        {--network=* : Only these networks (iwn, nwn, rwn, lwn); comma separated or repeated}
        {--limit= : Create at most this many drafts}
        {--dry-run : Show what would be created without writing}';

    protected $description = 'Create DRAFT routes (with GPX) from waymarked OpenStreetMap hiking relations in Greece';

    protected string $task = 'trails';

    protected function taskOptions(): array
    {
        $networks = [];
        foreach ((array) $this->option('network') as $value) {
            $networks = array_merge($networks, array_filter(array_map('trim', explode(',', (string) $value))));
        }

        return ['network' => $networks, 'limit' => is_numeric($this->option('limit')) ? (int) $this->option('limit') : null];
    }
}
