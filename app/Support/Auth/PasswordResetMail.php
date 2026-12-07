<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Bilingual reset-link email (the user's locale), pointing at the localized reset page. */
class PasswordResetMail
{
    public static function register(): void
    {
        ResetPassword::createUrlUsing(fn ($user, string $token) => self::url($user, $token));
        ResetPassword::toMailUsing(function ($user, string $token) {
            $locale = self::locale($user);
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

            return (new MailMessage)
                ->subject(__('password_reset.mail_subject', [], $locale))
                ->greeting(__('password_reset.mail_greeting', [], $locale))
                ->line(__('password_reset.mail_intro', [], $locale))
                ->action(__('password_reset.mail_action', [], $locale), self::url($user, $token))
                ->line(__('password_reset.mail_expire', ['count' => $minutes], $locale))
                ->line(__('password_reset.mail_ignore', [], $locale));
        });
    }

    public static function url($user, string $token): string
    {
        return lroute('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], self::locale($user));
    }

    private static function locale($user): string
    {
        return $user instanceof User && in_array($user->locale, ['el', 'en'], true) ? $user->locale : (string) config('app.default_locale', 'el');
    }
}
