<?php

namespace App\Jobs;

use App\Models\AppDevice;
use App\Models\AppNotification;
use App\Support\Notify\Push\ExpoPushProvider;
use App\Support\Notify\Push\FcmPushProvider;
use App\Support\Notify\Push\LogPushProvider;
use App\Support\Notify\Push\PushMessage;
use App\Support\Notify\Push\PushProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes one inbox notification to all of its user's devices.
 *
 * config('services.push.driver') (env PUSH_DRIVER):
 *  - log (default): log what would be sent, send nothing
 *  - null: do nothing
 *  - expo, fcm or both ("expo,fcm"): each device goes through its own provider
 *    (devices.provider); devices of a provider that is not enabled are skipped.
 * Tokens the service reports as unregistered are deleted.
 */
class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $notificationId) {}

    public function handle(): void
    {
        $notification = AppNotification::find($this->notificationId);
        if (! $notification || $notification->read_at) {
            return;
        }

        $devices = AppDevice::where('user_id', $notification->user_id)->get();
        if ($devices->isEmpty()) {
            return;
        }

        $message = new PushMessage(
            title: $notification->title,
            body: (string) $notification->body,
            data: ($notification->data ?? []) + ['notification_id' => $notification->id, 'type' => $notification->type],
            badge: AppNotification::where('user_id', $notification->user_id)->unread()->count(),
        );

        $dead = [];
        foreach (self::providers() as $provider => $sender) {
            $targets = $provider === '*' ? $devices : $devices->where('provider', $provider);
            if ($targets->isNotEmpty()) {
                $dead = [...$dead, ...$sender->send($targets->values(), $message)];
            }
        }

        if ($dead) {
            AppDevice::whereIn('token', array_unique($dead))->delete();
        }
    }

    /** @return array<string, PushProvider> provider name (or * for all) => sender */
    public static function providers(): array
    {
        $drivers = array_filter(array_map('trim', explode(',', (string) config('services.push.driver', 'log'))));
        if (in_array('null', $drivers, true) || $drivers === []) {
            return [];
        }
        if (in_array('log', $drivers, true)) {
            return ['*' => app(LogPushProvider::class)];
        }

        return array_filter([
            'expo' => in_array('expo', $drivers, true) ? app(ExpoPushProvider::class) : null,
            'fcm' => in_array('fcm', $drivers, true) ? app(FcmPushProvider::class) : null,
        ]);
    }
}
