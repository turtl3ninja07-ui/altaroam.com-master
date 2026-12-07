<?php

namespace App\Mail\Admin;

use App\Mail\Activity\ActivityMail;
use App\Models\Route;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the author that a submitted route was approved/published or rejected.
 * Queued by App\Observers\Notifications\RouteModerationObserver on the status
 * change (admin approve/reject actions, the edit form, …) in the author's locale.
 * $decision: approved | published | rejected
 */
class RouteModerated extends ActivityMail
{
    public function __construct(public Route $route, public string $decision, public ?string $reason = null) {}

    public function envelope(): Envelope
    {
        $key = $this->decision === 'rejected' ? 'rejected' : 'approved';

        return new Envelope(subject: __("notifications.route.subject_{$key}", ['title' => $this->route->tr('title')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.activity.route-moderated');
    }
}
