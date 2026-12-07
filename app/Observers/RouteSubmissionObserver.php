<?php

namespace App\Observers;

use App\Mail\Community\RouteSubmitted;
use App\Mail\Community\RouteSubmittedForReview;
use App\Models\Route;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A route entering `pending` (contributor dashboard, mobile API, admin, …):
 * queue a review request to every editor/admin and a "received" note to the author.
 * The legacy importer writes with DB::table(), so it never reaches this observer.
 * Switch: config('altaroam.notify_editors') (env NOTIFY_EDITORS, default true).
 */
class RouteSubmissionObserver
{
    public function created(Route $route): void
    {
        if ($route->status === 'pending') {
            $this->notify($route);
        }
    }

    public function updated(Route $route): void
    {
        if ($route->status === 'pending' && $route->wasChanged('status')) {
            $this->notify($route);
        }
    }

    private function notify(Route $route): void
    {
        if (! config('altaroam.notify_editors', true) || $route->is_autosave_draft || $route->trashed()) {
            return;
        }

        try {
            $author = $route->author;
            $editors = User::query()
                ->whereIn('role', ['admin', 'editor'])
                ->whereNotNull('email')->where('email', '!=', '')
                ->where('email_notifications', true)
                ->when($author, fn ($q) => $q->whereKeyNot($author->id))
                ->pluck('email')->unique();
            foreach ($editors as $email) {
                Mail::to($email)->queue(new RouteSubmittedForReview($route));
            }

            if ($author?->email && ! $author->canModerate() && ($author->email_notifications ?? true)) {
                Mail::to($author->email)->queue(new RouteSubmitted($route));
            }
        } catch (Throwable $e) {
            // Never fail a submission because mail could not be queued
            Log::warning('Route submission mail failed', ['route' => $route->id, 'error' => $e->getMessage()]);
        }
    }
}
