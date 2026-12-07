<?php

namespace App\Mail\Notices;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Base for transactional notices (stay requests, event sign-ups, partner
 * inquiries): branded Markdown theme, always queued, rendered in the
 * recipient's locale. Send through NoticeMail::deliver() so a mail problem
 * never breaks the form submission that triggered it.
 */
abstract class NoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** resources/views/vendor/mail/html/themes/altaroam.css */
    public $theme = 'altaroam';

    public static function deliver(?string $to, self $mail, ?string $locale = null): bool
    {
        if (blank($to)) {
            return false;
        }

        try {
            Mail::to($to)->locale(in_array($locale, ['el', 'en'], true) ? $locale : 'el')->queue($mail->afterCommit());

            return true;
        } catch (Throwable $e) {
            Log::warning('Notice mail failed', ['mail' => $mail::class, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
