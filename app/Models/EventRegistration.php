<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sign-up for an event: confirmed, on the waitlist, or cancelled. */
class EventRegistration extends Model
{
    public const STATUSES = ['confirmed', 'waitlist', 'cancelled'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reminder_sent_at' => 'datetime', 'spots' => 'integer'];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
