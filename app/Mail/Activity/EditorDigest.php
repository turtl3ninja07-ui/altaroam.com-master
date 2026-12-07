<?php

namespace App\Mail\Activity;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Weekly "waiting for review" summary for admins/editors (altaroam:editor-digest).
 * $digest is a plain array built by App\Support\Notifications\EditorDigestData.
 */
class EditorDigest extends ActivityMail
{
    public function __construct(public array $digest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('notifications.digest.subject', ['count' => $this->digest['total']]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.activity.editor-digest');
    }
}
