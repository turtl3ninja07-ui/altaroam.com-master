<?php

namespace App\Console\Commands\Osm;

class OsmWater extends OsmCommand
{
    protected $signature = 'altaroam:osm-water {route? : Route id or slug (default: all published routes with a GPX)}
        {--buffer= : Distance from the track in metres (default services.overpass.water_buffer)}
        {--dry-run : Show what would change without writing}';

    protected $description = 'Import springs, drinking water, taps and wells along route GPX tracks from OpenStreetMap';

    protected string $task = 'water';

    protected function taskOptions(): array
    {
        return ['route' => $this->argument('route'), 'buffer' => is_numeric($this->option('buffer')) ? (float) $this->option('buffer') : null];
    }
}
