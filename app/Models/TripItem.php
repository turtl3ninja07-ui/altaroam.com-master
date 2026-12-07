<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One stop of a trip day: a route (item_type "route") or a refuge night ("refuge"). */
class TripItem extends Model
{
    public const TYPES = ['route', 'refuge'];

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['day' => 'integer', 'position' => 'integer', 'item_id' => 'integer'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
