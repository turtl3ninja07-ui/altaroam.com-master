<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone (or browser) that receives push notifications for a user: an Expo or FCM token. */
class AppDevice extends Model
{
    public const PROVIDERS = ['expo', 'fcm'];

    public const PLATFORMS = ['ios', 'android', 'web'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
