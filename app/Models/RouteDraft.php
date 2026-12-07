<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RouteDraft extends Model
{
    protected $table = 'route_drafts';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['payload' => 'array', 'updated_at' => 'datetime'];
    }
}
