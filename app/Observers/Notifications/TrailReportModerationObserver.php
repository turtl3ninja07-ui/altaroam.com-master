<?php

namespace App\Observers\Notifications;

use App\Mail\Activity\TrailReportModerated;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use App\Support\Notify\Notify;

/** Reporter email when a moderator publishes or rejects a pending trail report (website or app). */
class TrailReportModerationObserver
{
    public function updated(TrailReport $report): void
    {
        if (! $report->wasChanged('moderation_status') || ! $report->user_id
            || $report->getOriginal('moderation_status') !== 'pending'
            || ! in_array($report->moderation_status, ['published', 'rejected'], true)
            || auth()->id() === (int) $report->user_id) {
            return;
        }

        $user = User::find($report->user_id);
        $route = Route::withTrashed()->find($report->route_id);
        ActivityMailer::send($user, new TrailReportModerated($report, $route, $report->moderation_status));
        Notify::user($user, 'trail_report_moderated', ['title' => fn ($locale) => $route?->tr('title', $locale)],
            ['screen' => 'route', 'id' => (int) $report->route_id, 'slug' => $route?->slug, 'trail_report_id' => $report->id],
            $report->moderation_status);
    }
}
