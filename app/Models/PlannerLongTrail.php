<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A long-distance trail (Menalon, Corfu Trail, E4…) whose stages the planner v2 shows in green. */
class PlannerLongTrail extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['osm_relation_ids' => 'array', 'is_active' => 'boolean', 'sort' => 'integer'];
    }
}
