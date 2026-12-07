<?php

namespace App\Observers\Notifications;

use App\Models\Refuge;
use App\Models\RefugeRequest;
use App\Models\User;
use App\Support\Notify\Notify;

/**
 * App notification to the requester (when the stay request belongs to an
 * account) when the refuge manager marks it answered or archives it. The
 * manager answers by email/phone, so there is no email from us here.
 */
class StayRequestObserver
{
    public function updated(RefugeRequest $stay): void
    {
        if (! $stay->wasChanged('status') || ! $stay->user_id || ! in_array($stay->status, ['answered', 'archived'], true)
            || auth()->id() === (int) $stay->user_id) {
            return;
        }

        $refuge = Refuge::find($stay->refuge_id);
        Notify::user(User::find($stay->user_id), 'stay_request_updated', [
            'refuge' => fn ($locale) => $refuge?->tr('title', $locale),
            'date' => fn () => $stay->arrival_date?->locale(app()->getLocale())->isoFormat('D MMMM YYYY'),
        ], ['screen' => 'refuge', 'id' => (int) $stay->refuge_id, 'slug' => $refuge?->slug, 'stay_request_id' => $stay->id], $stay->status);
    }
}
