<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One run of an OpenStreetMap pipeline task (CLI or /admin/osm). */
class OsmRun extends Model
{
    protected $table = 'osm_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'stats' => 'array', 'dry_run' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['queued', 'running'], true);
    }
}
