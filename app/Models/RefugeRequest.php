<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A "Request a stay" submission (a request, never a confirmed booking). */
class RefugeRequest extends Model
{
    public const STATUSES = ['new', 'answered', 'archived'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['arrival_date' => 'date', 'answered_at' => 'datetime'];
    }

    public function refuge(): BelongsTo
    {
        return $this->belongsTo(Refuge::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function departureDate(): CarbonInterface
    {
        return $this->arrival_date->copy()->addDays($this->nights);
    }
}
