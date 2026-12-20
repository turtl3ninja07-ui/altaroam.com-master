<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member's plan from the trip planner, kept whole (compressed JSON) under the planner's own id. */
class PlannerUserPlan extends Model
{
    /** Plans one member may keep. */
    public const MAX_PER_USER = 200;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'distance_km' => 'float', 'client_updated' => 'integer'];
    }

    /** The planner page opening this plan. */
    public function openUrl(?string $locale = null): string
    {
        return lroute('trips.plan', [], $locale).'#p='.$this->client_id;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
