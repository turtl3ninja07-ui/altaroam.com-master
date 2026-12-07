<?php

namespace App\Mail\Notices;

use App\Models\RefugeRequest;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the refuge (contact email / manager / CONTACT_EMAIL): a new stay request. */
class StayRequested extends NoticeMail
{
    public function __construct(public RefugeRequest $stay) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->stay->email, $this->stay->name)],
            subject: __('stays.mail.manager_subject', ['refuge' => $this->stay->refuge->tr('title'), 'date' => $this->stay->arrival_date->format('d/m/Y')]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notices.stay-requested');
    }
}
