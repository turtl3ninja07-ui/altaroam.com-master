<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user follows a route region: queued email when a new route is published there. */
class RegionFollow extends Model
{
    protected $primaryKey = null;

    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $guarded = [];

    public function region(): BelongsTo
    {
        return $this->belongsTo(RouteRegion::class, 'route_region_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
