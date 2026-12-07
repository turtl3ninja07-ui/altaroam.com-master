<?php

namespace App\Observers\Notifications;

use App\Mail\Admin\RouteModerated;
use App\Models\Route;
use App\Support\Notifications\ActivityMailer;
use App\Support\Notify\Notify;

/**
 * Author email when a moderator decides on their route:
 *  pending → published  = approved
 *  draft   → published  = published (by a moderator other than the author)
 *  pending → draft with meta.moderation.status = rejected (RouteResource reject action) = rejected
 * Entering `pending` is handled by App\Observers\RouteSubmissionObserver.
 */
class RouteModerationObserver
{
    public function updated(Route $route): void
    {
        if (! $route->wasChanged('status') || $route->is_autosave_draft) {
            return;
        }

        $from = $route->getOriginal('status');
        $to = $route->status;
        $actor = auth()->user();
        $author = $route->author;
        if (! $author || ($actor && $actor->id === $author->id)) {
            return;
        }

        $moderation = is_array($route->meta) ? ($route->meta['moderation'] ?? null) : null;
        [$decision, $reason] = match (true) {
            $from === 'pending' && $to === 'published' => ['approved', null],
            $from === 'draft' && $to === 'published' && (bool) $actor?->canModerate() => ['published', null],
            $from === 'pending' && $to === 'draft' && ($moderation['status'] ?? null) === 'rejected' => ['rejected', $moderation['reason'] ?? null],
            default => [null, null],
        };

        if ($decision) {
            ActivityMailer::send($author, new RouteModerated($route, $decision, filled($reason) ? $reason : null));
            Notify::user($author, 'route_moderated', [
                'title' => fn ($locale) => $route->tr('title', $locale),
                'reason' => fn () => filled($reason) ? __('app_notifications.reason', ['reason' => $reason]) : '',
            ], $decision === 'rejected'
                ? ['screen' => 'my_route', 'id' => $route->id]
                : ['screen' => 'route', 'id' => $route->id, 'slug' => $route->slug], $decision);
        }
    }
}
