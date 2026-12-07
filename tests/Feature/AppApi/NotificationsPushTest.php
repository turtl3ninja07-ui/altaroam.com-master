<?php

use App\Jobs\SendPushNotification;
use App\Models\AppDevice;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\Notify\Push\ExpoPushProvider;
use App\Support\Notify\Push\FcmPushProvider;
use App\Support\Notify\Push\PushMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    $this->notification = AppNotification::create([
        'user_id' => $this->user->id, 'type' => 'hazard_alert', 'title' => 'Προειδοποίηση: Κατολίσθηση',
        'body' => 'Αφορά διαδρομή που έχεις αποθηκεύσει: Όλυμπος', 'data' => ['screen' => 'alert', 'id' => 7],
    ]);
});

function device(User $user, string $token, string $provider = 'expo'): AppDevice
{
    return AppDevice::create(['user_id' => $user->id, 'token' => $token, 'provider' => $provider, 'platform' => 'ios']);
}

it('sends the Expo payload and deletes devices that are no longer registered', function () {
    config(['services.push.driver' => 'expo', 'services.push.expo.access_token' => 'expo-secret']);
    device($this->user, 'ExponentPushToken[alive]');
    device($this->user, 'ExponentPushToken[dead]');
    device($this->user, 'fcm-token', 'fcm'); // not enabled: skipped
    Http::fake([ExpoPushProvider::URL => Http::response(['data' => [
        ['status' => 'ok', 'id' => 'a'],
        ['status' => 'error', 'message' => 'not registered', 'details' => ['error' => 'DeviceNotRegistered']],
    ]])]);

    (new SendPushNotification($this->notification->id))->handle();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $messages = $request->data();

        return $request->url() === ExpoPushProvider::URL
            && $request->hasHeader('Authorization', 'Bearer expo-secret')
            && count($messages) === 2
            && $messages[0]['to'] === 'ExponentPushToken[alive]'
            && $messages[0]['title'] === 'Προειδοποίηση: Κατολίσθηση'
            && $messages[0]['body'] === 'Αφορά διαδρομή που έχεις αποθηκεύσει: Όλυμπος'
            && $messages[0]['data'] == ['screen' => 'alert', 'id' => 7, 'notification_id' => $this->notification->id, 'type' => 'hazard_alert']
            && $messages[0]['badge'] === 1
            && $messages[0]['sound'] === 'default';
    });
    expect(AppDevice::pluck('token')->sort()->values()->all())->toBe(['ExponentPushToken[alive]', 'fcm-token']);
});

it('sends Expo messages in batches of 100', function () {
    Http::fake([ExpoPushProvider::URL => Http::response(['data' => []])]);
    $devices = collect(range(1, 150))->map(fn ($i) => new AppDevice(['token' => "ExponentPushToken[{$i}]", 'provider' => 'expo']));

    (new ExpoPushProvider)->send($devices, new PushMessage('t', 'b'));

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => count($request->data()) === 100);
    Http::assertSent(fn (Request $request) => count($request->data()) === 50);
});

it('only logs with the default log driver and sends nothing', function () {
    Log::spy();
    device($this->user, 'ExponentPushToken[x]');

    (new SendPushNotification($this->notification->id))->handle();

    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => $message === 'Push (log driver)' && $context['title'] === 'Προειδοποίηση: Κατολίσθηση');
});

it('skips notifications already read in the app', function () {
    config(['services.push.driver' => 'expo']);
    device($this->user, 'ExponentPushToken[x]');
    $this->notification->update(['read_at' => now()]);

    (new SendPushNotification($this->notification->id))->handle();

    Http::assertNothingSent();
});

it('sends through FCM HTTP v1 with a signed service-account JWT and prunes unregistered tokens', function () {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $path = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($path, json_encode([
        'type' => 'service_account', 'project_id' => 'altaroam-app', 'client_email' => 'push@altaroam-app.iam.gserviceaccount.com',
        'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token',
    ]));
    config(['services.push.driver' => 'expo,fcm', 'services.push.fcm.credentials' => $path]);
    device($this->user, 'fcm-alive', 'fcm');
    device($this->user, 'fcm-dead', 'fcm');

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => fn (Request $request) => $request['message']['token'] === 'fcm-dead'
            ? Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404)
            : Http::response(['name' => 'projects/altaroam-app/messages/1']),
    ]);

    (new SendPushNotification($this->notification->id))->handle();
    unlink($path);

    Http::assertSent(function (Request $request) use ($key) {
        if ($request->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        [$header, $claims, $signature] = explode('.', $request['assertion']);
        $decoded = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);
        $valid = openssl_verify("{$header}.{$claims}", base64_decode(strtr($signature, '-_', '+/')), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256);

        return $valid === 1 && $decoded['iss'] === 'push@altaroam-app.iam.gserviceaccount.com' && $decoded['scope'] === FcmPushProvider::SCOPE;
    });
    Http::assertSent(fn (Request $request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/altaroam-app/messages:send'
        && $request->hasHeader('Authorization', 'Bearer ya29.test')
        && $request['message']['notification'] === ['title' => 'Προειδοποίηση: Κατολίσθηση', 'body' => 'Αφορά διαδρομή που έχεις αποθηκεύσει: Όλυμπος']
        && $request['message']['data']['id'] === '7');
    expect(AppDevice::pluck('token')->all())->toBe(['fcm-alive']);
});

it('skips FCM without credentials instead of failing', function () {
    config(['services.push.driver' => 'fcm', 'services.push.fcm.credentials' => null]);
    device($this->user, 'fcm-token', 'fcm');

    (new SendPushNotification($this->notification->id))->handle();

    Http::assertNothingSent();
    expect(AppDevice::count())->toBe(1);
});
