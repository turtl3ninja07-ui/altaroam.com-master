<?php

namespace App\Mail\Community;

use App\Models\Route;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells editors/admins that a route is waiting in the moderation queue. */
class RouteSubmittedForReview extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Route $route)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Νέα διαδρομή προς έλεγχο: «{$this->route->title}»");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.community.route-review', with: [
            'author' => $this->route->author,
            'reviewUrl' => route('admin.routes.edit', $this->route->id),
            'previewUrl' => filled($this->route->slug) ? route('routes.show', $this->route->slug) : null,
        ]);
    }
}
