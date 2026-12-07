<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class RouteStage extends Model
{
    use HasTranslations;

    protected $table = 'route_stages';

    protected array $translatable = ['title', 'description', 'attention', 'start', 'finish'];

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['map_bounds' => 'array', 'extra' => 'array', 'last_verified_at' => 'date', 'distance_km' => 'float'];
    }
}
