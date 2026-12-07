<?php

namespace App\Console\Commands\Osm;

class OsmRefuges extends OsmCommand
{
    protected $signature = 'altaroam:osm-refuges {--dry-run : Show what would change without writing}';

    protected $description = 'Match refuges to OpenStreetMap huts/shelters and fill in their coordinates (high-confidence) or review suggestions';

    protected string $task = 'refuges';
}
