<?php

namespace App\Mail\Activity;

use App\Models\Route;
use App\Models\TrailReport;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A trail report the user sent from the website or the app was published or rejected by a moderator. */
class TrailReportModerated extends ActivityMail
{
    /** @param  string  $decision  published | rejected */
    public function __construct(public TrailReport $report, public ?Route $route, public string $decision) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("notifications.report.subject_{$this->decision}", [
            'title' => $this->route?->tr('title') ?? 'AltaRoam',
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.activity.trail-report-moderated');
    }
}
