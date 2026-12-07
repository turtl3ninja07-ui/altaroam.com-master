<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RouteTimelineEntry extends Model
{
    protected $table = 'route_timeline_entries';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
