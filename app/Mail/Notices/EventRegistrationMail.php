<?php

namespace App\Mail\Notices;

use App\Models\EventRegistration;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Event sign-up emails. $kind: confirmed (you're in), waitlist (you're on the
 * waitlist), promoted (a spot opened up), reminder (the day before), cancelled
 * (you cancelled) or event_cancelled (the organiser cancelled the event).
 */
class EventRegistrationMail extends NoticeMail
{
    public const KINDS = ['confirmed', 'waitlist', 'promoted', 'reminder', 'cancelled', 'event_cancelled'];

    public function __construct(public EventRegistration $registration, public string $kind) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("events.mail.subject_{$this->kind}", ['title' => $this->registration->event->tr('title')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notices.event-registration');
    }
}
