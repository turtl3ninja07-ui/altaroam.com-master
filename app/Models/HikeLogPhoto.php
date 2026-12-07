<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A photo of a hike log; coordinates come from EXIF GPS or manual placement on the track. */
class HikeLogPhoto extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'position' => 'integer'];
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(HikeLog::class, 'hike_log_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function isPlaced(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
