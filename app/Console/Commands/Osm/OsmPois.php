<?php

namespace App\Console\Commands\Osm;

class OsmPois extends OsmCommand
{
    protected $signature = 'altaroam:osm-pois {route? : Route id or slug (default: all published routes with a GPX)}
        {--buffer= : Distance from the track in metres (default services.overpass.poi_buffer; huts use hut_buffer)}
        {--dry-run : Show what would change without writing}';

    protected $description = 'Import peaks, saddles, passes, viewpoints, caves and nearby huts along route GPX tracks from OpenStreetMap';

    protected string $task = 'pois';

    protected function taskOptions(): array
    {
        return ['route' => $this->argument('route'), 'buffer' => is_numeric($this->option('buffer')) ? (float) $this->option('buffer') : null];
    }
}
