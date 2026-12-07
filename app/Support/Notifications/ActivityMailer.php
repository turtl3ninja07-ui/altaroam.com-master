<?php

namespace App\Support\Notifications;

use App\Mail\Activity\ActivityMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Single entry point for activity emails (moderation results, join requests,
 * editor digest): respects users.email_notifications, queues on the default
 * (database) queue and renders in the recipient's locale (el by default).
 */
class ActivityMailer
{
    public static function send(?User $user, ActivityMail $mail): bool
    {
        if (! $user || blank($user->email) || ! self::wantsEmail($user)) {
            return false;
        }

        try {
            Mail::to($user->email, $user->display_name ?: null)
                ->locale(self::locale($user))
                ->queue($mail->forRecipient($user));

            return true;
        } catch (Throwable $e) {
            // A mail problem must never break the moderation action that triggered it
            Log::warning('Activity mail failed', ['mail' => $mail::class, 'user' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** The column defaults to true; a freshly created model may not have it loaded yet. */
    public static function wantsEmail(User $user): bool
    {
        return (bool) ($user->email_notifications ?? true);
    }

    public static function locale(User $user): string
    {
        return in_array($user->locale, ['el', 'en'], true) ? $user->locale : 'el';
    }

    /** Permanent signed link (no expiry): one click turns all activity emails off. */
    public static function unsubscribeUrl(User $user): string
    {
        return URL::signedRoute('notifications.unsubscribe', ['user' => $user->id]);
    }
}
