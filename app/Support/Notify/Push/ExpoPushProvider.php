<?php

namespace App\Support\Notify\Push;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

/**
 * Expo push service (https://docs.expo.dev/push-notifications/sending-notifications/):
 * batches of at most 100 messages; tickets come back in the same order, and a
 * `DeviceNotRegistered` error means the token is dead and gets deleted.
 * EXPO_ACCESS_TOKEN is only needed when "enhanced push security" is on.
 */
class ExpoPushProvider implements PushProvider
{
    public const URL = 'https://exp.host/--/api/v2/push/send';

    public const BATCH = 100;

    public function send(Collection $devices, PushMessage $message): array
    {
        $dead = [];
        foreach ($devices->values()->chunk(self::BATCH) as $chunk) {
            $chunk = $chunk->values();
            $payload = $chunk->map(fn ($device) => array_filter([
                'to' => $device->token,
                'title' => $message->title,
                'body' => $message->body,
                'data' => $message->data ?: new stdClass,
                'sound' => 'default',
                'badge' => $message->badge,
                'priority' => 'high',
                'channelId' => 'default',
            ], fn ($value) => $value !== null))->all();

            try {
                $request = Http::acceptJson()->asJson()->timeout(15);
                if ($token = config('services.push.expo.access_token')) {
                    $request = $request->withToken($token);
                }
                $response = $request->post(self::URL, $payload);
            } catch (Throwable $e) {
                Log::warning('Expo push failed', ['error' => $e->getMessage()]);

                continue;
            }

            if (! $response->successful()) {
                Log::warning('Expo push rejected', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

                continue;
            }

            foreach ((array) $response->json('data', []) as $i => $ticket) {
                if (($ticket['status'] ?? null) === 'error' && ($ticket['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($chunk[$i])) {
                    $dead[] = $chunk[$i]->token;
                }
            }
        }

        return $dead;
    }
}
