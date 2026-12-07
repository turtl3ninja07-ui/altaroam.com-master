<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A date range on the refuge calendar: open, closed or full (inclusive dates). */
class RefugeAvailability extends Model
{
    public const STATUSES = ['open', 'closed', 'full'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function refuge(): BelongsTo
    {
        return $this->belongsTo(Refuge::class);
    }
}
