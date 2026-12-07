<?php

namespace App\Console\Commands\Osm;

class OsmPlaces extends OsmCommand
{
    protected $signature = 'altaroam:osm-places {route? : Route id or slug (default: all published routes)}
        {--dry-run : Show what would change without writing}';

    protected $description = 'Import villages, towns and cities around route starts from OpenStreetMap';

    protected string $task = 'places';

    protected function taskOptions(): array
    {
        return ['route' => $this->argument('route')];
    }
}
