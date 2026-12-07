<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A user flagged a public hike log (the log is hidden until an editor reviews it). */
class HikeLogReport extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function log(): BelongsTo
    {
        return $this->belongsTo(HikeLog::class, 'hike_log_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
