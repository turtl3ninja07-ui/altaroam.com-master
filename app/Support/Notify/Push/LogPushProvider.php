<?php

namespace App\Support\Notify\Push;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/** Default driver: writes what would be sent to the log, sends nothing. */
class LogPushProvider implements PushProvider
{
    public function send(Collection $devices, PushMessage $message): array
    {
        Log::info('Push (log driver)', [
            'devices' => $devices->map(fn ($device) => $device->provider.':'.$device->platform.':'.substr($device->token, 0, 24))->values()->all(),
            'title' => $message->title,
            'body' => $message->body,
            'data' => $message->data,
        ]);

        return [];
    }
}
