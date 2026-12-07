<?php

namespace App\Mail\Activity;

use App\Http\Controllers\Community\RegionFollowController;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A new route was published in a region the user follows. Unsubscribe = stop following that region. */
class NewRouteInRegion extends ActivityMail
{
    public function __construct(public Route $route, public RouteRegion $region) {}

    public function forRecipient(User $user): static
    {
        parent::forRecipient($user);
        $this->unsubscribeUrl = RegionFollowController::unsubscribeUrl($user, $this->region);

        return $this;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('community.mail.subject', [
            'region' => $this->region->tr('name'),
            'title' => $this->route->tr('title'),
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.activity.new-route-in-region');
    }
}
