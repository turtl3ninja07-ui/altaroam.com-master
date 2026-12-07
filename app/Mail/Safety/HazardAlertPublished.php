<?php

namespace App\Mail\Safety;

use App\Mail\Activity\ActivityMail;
use App\Models\HazardAlert;
use App\Models\Route;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A closure / hazard alert now affects routes the recipient saved. Sent by App\Jobs\NotifyHazardAlert. */
class HazardAlertPublished extends ActivityMail
{
    /** @param  Collection<int, Route>  $routes  the recipient's saved routes the alert applies to */
    public function __construct(public HazardAlert $alert, public Collection $routes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('safety.mail.subject', [
            'type' => __("safety.types.{$this->alert->type}"),
            'title' => $this->alert->tr('title'),
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.safety.hazard-alert');
    }
}
