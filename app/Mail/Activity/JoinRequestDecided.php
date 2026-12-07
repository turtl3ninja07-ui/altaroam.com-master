<?php

namespace App\Mail\Activity;

use App\Models\Organization;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** An EcoSystem join request (organization_members, status pending) was approved or rejected. */
class JoinRequestDecided extends ActivityMail
{
    /** @param  string  $decision  approved | rejected */
    public function __construct(public Organization $organization, public string $decision, public ?string $role = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("notifications.join.subject_{$this->decision}", ['name' => $this->organization->tr('title')]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.activity.join-request-decided');
    }
}
