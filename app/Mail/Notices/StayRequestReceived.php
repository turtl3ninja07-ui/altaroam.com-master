<?php

namespace App\Mail\Notices;

use App\Models\RefugeRequest;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the requester: we forwarded your request (not a confirmed booking). */
class StayRequestReceived extends NoticeMail
{
    public function __construct(public RefugeRequest $stay) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('stays.mail.requester_subject', ['refuge' => $this->stay->refuge->tr('title')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notices.stay-received');
    }
}
