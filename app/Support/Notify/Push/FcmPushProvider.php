<?php

namespace App\Support\Notify\Push;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Firebase Cloud Messaging HTTP v1, without an SDK: a service-account JWT
 * (RS256, signed with openssl) is exchanged for an OAuth access token (cached
 * ~50 minutes), then one messages:send call per device. An UNREGISTERED error
 * means the token is dead and gets deleted.
 *
 * Env: FIREBASE_CREDENTIALS = path to the service-account JSON,
 * FIREBASE_PROJECT_ID (optional, defaults to the JSON's project_id).
 */
class FcmPushProvider implements PushProvider
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function send(Collection $devices, PushMessage $message): array
    {
        try {
            $credentials = $this->credentials();
            $accessToken = $this->accessToken($credentials);
        } catch (Throwable $e) {
            Log::warning('FCM push not configured', ['error' => $e->getMessage()]);

            return [];
        }

        $projectId = config('services.push.fcm.project_id') ?: $credentials['project_id'];
        $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        // FCM data values must be strings
        $data = collect($message->data)->map(fn ($value) => is_scalar($value) ? (string) $value : json_encode($value))->all();

        $dead = [];
        foreach ($devices as $device) {
            $payload = ['message' => array_filter([
                'token' => $device->token,
                'notification' => ['title' => $message->title, 'body' => $message->body],
                'data' => $data ?: null,
                'android' => ['priority' => 'high', 'notification' => ['sound' => 'default', 'channel_id' => 'default']],
                'apns' => ['payload' => ['aps' => array_filter(['sound' => 'default', 'badge' => $message->badge], fn ($v) => $v !== null)]],
            ])];

            try {
                $response = Http::acceptJson()->asJson()->timeout(15)->withToken($accessToken)->post($url, $payload);
            } catch (Throwable $e) {
                Log::warning('FCM push failed', ['error' => $e->getMessage()]);

                continue;
            }

            if ($response->successful()) {
                continue;
            }
            $codes = collect($response->json('error.details', []))->pluck('errorCode')->push($response->json('error.status'))->filter();
            if ($codes->contains('UNREGISTERED') || ($response->status() === 404 && $codes->contains('NOT_FOUND'))) {
                $dead[] = $device->token;
            } else {
                Log::warning('FCM push rejected', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            }
        }

        return $dead;
    }

    /** @return array{client_email: string, private_key: string, project_id: string, token_uri?: string} */
    public function credentials(): array
    {
        $path = (string) config('services.push.fcm.credentials');
        if ($path === '' || ! is_readable($path)) {
            throw new RuntimeException('FIREBASE_CREDENTIALS is not set or not readable');
        }
        $json = json_decode((string) file_get_contents($path), true);
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new RuntimeException('FIREBASE_CREDENTIALS is not a service-account JSON');
        }
        $json['project_id'] ??= (string) config('services.push.fcm.project_id');

        return $json;
    }

    public function accessToken(array $credentials): string
    {
        return Cache::remember('push:fcm:token:'.md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials) {
            $tokenUri = $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $response = Http::asForm()->acceptJson()->timeout(15)->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => self::jwt($credentials, $tokenUri),
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException('FCM OAuth token request failed: '.$response->status());
            }

            return $token;
        });
    }

    public static function jwt(array $credentials, string $audience): string
    {
        $now = time();
        $segments = [
            self::base64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64url(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $audience,
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];
        $key = openssl_pkey_get_private($credentials['private_key']);
        if ($key === false || ! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the FCM service-account JWT');
        }
        $segments[] = self::base64url($signature);

        return implode('.', $segments);
    }

    private static function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
