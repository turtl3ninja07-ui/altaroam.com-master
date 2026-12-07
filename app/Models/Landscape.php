<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Landscape extends Model
{
    protected $table = 'landscapes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['aliases' => 'array', 'title_eligible' => 'boolean'];
    }
}
