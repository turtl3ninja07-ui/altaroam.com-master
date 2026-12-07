<?php

namespace App\Console\Commands\Osm;

class OsmProtectedAreas extends OsmCommand
{
    protected $signature = 'altaroam:osm-protected-areas
        {--tag-only : Skip the OSM download, only re-tag routes against the stored areas}
        {--route= : Only tag this route (id or slug)}
        {--dry-run : Show what would change without writing}';

    protected $description = 'Import protected areas (national parks, Natura 2000, reserves) from OpenStreetMap and tag the routes inside them';

    protected string $task = 'protected-areas';

    protected function taskOptions(): array
    {
        return ['tag_only' => (bool) $this->option('tag-only') ?: null, 'route' => $this->option('route')];
    }
}
