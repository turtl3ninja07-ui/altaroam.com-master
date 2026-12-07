<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RouteCertification extends Model
{
    protected $table = 'route_certifications';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
