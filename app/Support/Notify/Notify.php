<?php

namespace App\Support\Notify;

use App\Jobs\SendPushNotification;
use App\Models\AppDevice;
use App\Models\AppNotification;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Single entry point for app notifications: renders title/body from
 * lang/{el,en}/app_notifications.php in the recipient's language (users.locale,
 * Greek by default), stores the inbox row and queues a push when the user has a
 * device and has not turned the type off. Emails are sent separately, as before.
 *
 *   Notify::user($user, 'route_moderated', ['title' => fn ($locale) => $route->tr('title', $locale)],
 *       ['screen' => 'route', 'id' => $route->id], kind: 'approved');
 *
 * Param values may be closures receiving the recipient's locale. `data` is the
 * app's deep link: {screen: route|event|refuge|alert|organization|…, id, …}.
 */
class Notify
{
    use Localizable;

    public const TYPES = [
        'hazard_alert',
        'region_new_route',
        'event_reminder',
        'event_registration',
        'route_moderated',
        'trail_report_moderated',
        'join_request_decided',
        'stay_request_updated',
        'hike_log_hidden',
    ];

    public static function user(?User $user, string $type, array $params = [], array $data = [], ?string $kind = null): ?AppNotification
    {
        if (! $user?->exists || ! in_array($type, self::TYPES, true)) {
            return null;
        }

        try {
            $locale = ActivityMailer::locale($user);
            [$title, $body] = (new self)->withLocale($locale, function () use ($type, $kind, $params, $locale) {
                $params = array_map(fn ($value) => (string) ($value instanceof Closure ? $value($locale) : $value), $params);
                $key = 'app_notifications.types.'.$type.($kind ? '.'.$kind : '');

                return [__("{$key}.title", $params), __("{$key}.body", $params)];
            });

            $notification = AppNotification::create([
                'user_id' => $user->id,
                'type' => $type,
                'kind' => $kind,
                'title' => Str::limit(strip_tags($title), 250),
                'body' => trim(strip_tags($body)),
                'data' => $data ?: null,
            ]);

            if (self::wantsPush($user, $type) && config('services.push.driver', 'log') !== 'null'
                && AppDevice::where('user_id', $user->id)->exists()) {
                SendPushNotification::dispatch($notification->id)->afterCommit();
            }

            return $notification;
        } catch (Throwable $e) {
            // A notification problem must never break the action that triggered it
            Log::warning('App notification failed', ['type' => $type, 'user' => $user->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public static function wantsPush(User $user, string $type): bool
    {
        return (bool) (NotificationPreference::where('user_id', $user->id)->where('type', $type)->value('push') ?? true);
    }

    /** @return array<string, bool> push on/off per type (defaults on) */
    public static function preferences(User $user): array
    {
        $stored = NotificationPreference::where('user_id', $user->id)->pluck('push', 'type');

        return collect(self::TYPES)->mapWithKeys(fn ($type) => [$type => (bool) ($stored[$type] ?? true)])->all();
    }
}
