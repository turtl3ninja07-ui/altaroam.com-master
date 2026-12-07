<?php

namespace App\Mail\Community;

use App\Models\Route;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Confirms to the author that the route was received and awaits review. */
class RouteSubmitted extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Route $route)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Λάβαμε τη διαδρομή «{$this->route->title}»");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.community.route-submitted', with: [
            'author' => $this->route->author,
            'dashboardUrl' => route('dashboard.routes.index'),
        ]);
    }
}
