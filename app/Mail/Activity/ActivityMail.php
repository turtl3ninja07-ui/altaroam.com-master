<?php

namespace App\Mail\Activity;

use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Base for AltaRoam activity emails: branded Markdown theme, recipient
 * greeting and a signed one-click unsubscribe link (footer + List-Unsubscribe
 * headers). Always sent through ActivityMailer::send(), which queues the mail
 * in the recipient's locale and skips users who opted out.
 */
abstract class ActivityMail extends Mailable
{
    use Queueable, SerializesModels;

    /** resources/views/vendor/mail/html/themes/altaroam.css */
    public $theme = 'altaroam';

    public ?string $recipientName = null;

    public ?string $unsubscribeUrl = null;

    public function forRecipient(User $user): static
    {
        $this->recipientName = $user->display_name ?: $user->username;
        $this->unsubscribeUrl = ActivityMailer::unsubscribeUrl($user);

        return $this;
    }

    public function headers(): Headers
    {
        return new Headers(text: $this->unsubscribeUrl ? [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ] : []);
    }
}
