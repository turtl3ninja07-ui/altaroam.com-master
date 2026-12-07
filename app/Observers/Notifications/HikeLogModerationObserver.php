<?php

namespace App\Observers\Notifications;

use App\Models\HikeLog;
use App\Models\Route;
use App\Models\User;
use App\Support\Notify\Notify;

/**
 * App notification to the hiker when their log's moderation status changes:
 *  published → reported (a user flag hides it until review)  = reported
 *  any       → rejected (an editor removed it)                = rejected
 *  reported/rejected → published (an editor restored it)      = restored
 * No email exists for this; app only.
 */
class HikeLogModerationObserver
{
    public function updated(HikeLog $log): void
    {
        if (! $log->wasChanged('moderation_status') || ! $log->user_id || auth()->id() === (int) $log->user_id) {
            return;
        }

        $kind = match ($log->moderation_status) {
            'reported' => $log->getOriginal('moderation_status') === 'published' ? 'reported' : null,
            'rejected' => 'rejected',
            'published' => 'restored',
            default => null,
        };
        if (! $kind) {
            return;
        }

        $route = Route::withTrashed()->find($log->route_id);
        Notify::user(User::find($log->user_id), 'hike_log_hidden', ['title' => fn ($locale) => $route?->tr('title', $locale)],
            ['screen' => 'route', 'id' => (int) $log->route_id, 'slug' => $route?->slug, 'hike_log_id' => $log->id], $kind);
    }
}
