<?php

namespace App\Mail\Notices;

use App\Models\PartnerInquiry;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To CONTACT_EMAIL: a new "Become a partner" inquiry. */
class PartnerInquiryReceived extends NoticeMail
{
    public function __construct(public PartnerInquiry $inquiry) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->inquiry->email, $this->inquiry->contact_name)],
            subject: __('partners.mail.subject', ['name' => $this->inquiry->business_name]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notices.partner-inquiry');
    }
}
