<?php

use App\Models\AppDevice;
use App\Models\AppNotification;
use App\Models\NotificationPreference;
use App\Models\User;

require_once __DIR__.'/AppApiHelpers.php';

function inboxRow(User $user, array $attributes = []): AppNotification
{
    return AppNotification::create(array_merge([
        'user_id' => $user->id, 'type' => 'route_moderated', 'kind' => 'approved',
        'title' => 'Η διαδρομή σου δημοσιεύτηκε', 'body' => '…', 'data' => ['screen' => 'route', 'id' => 1],
    ], $attributes));
}

it('requires a token for every notifications endpoint', function () {
    $this->postJson(APP_API.'/devices', [])->assertUnauthorized();
    $this->deleteJson(APP_API.'/devices/abc')->assertUnauthorized();
    $this->getJson(APP_API.'/notifications')->assertUnauthorized();
    $this->getJson(APP_API.'/notifications/unread-count')->assertUnauthorized();
    $this->postJson(APP_API.'/notifications/read-all')->assertUnauthorized();
    $this->getJson(APP_API.'/notification-preferences')->assertUnauthorized();
    $this->putJson(APP_API.'/notification-preferences')->assertUnauthorized();
});

it('registers, refreshes, moves and removes a push device', function () {
    [$user, $token] = appUser();
    [$other, $otherToken] = appUser();
    $body = ['token' => 'ExponentPushToken[abc]', 'provider' => 'expo', 'platform' => 'android', 'app_version' => '1.0.0'];

    $this->withToken($token)->postJson(APP_API.'/devices?lang=en', $body)->assertCreated()
        ->assertJsonPath('data.token', 'ExponentPushToken[abc]')->assertJsonPath('data.locale', 'en');
    $this->withToken($token)->postJson(APP_API.'/devices', [...$body, 'app_version' => '1.1.0'])->assertOk()
        ->assertJsonPath('data.app_version', '1.1.0');
    $this->withToken($token)->postJson(APP_API.'/devices', ['token' => 'x', 'provider' => 'apns', 'platform' => 'ios'])
        ->assertUnprocessable()->assertJsonValidationErrors('provider');
    expect(AppDevice::count())->toBe(1);

    // Another user cannot remove it; signing in on the same phone moves it
    app('auth')->forgetGuards();
    $this->withToken($otherToken)->deleteJson(APP_API.'/devices/'.rawurlencode('ExponentPushToken[abc]'))->assertNoContent();
    expect(AppDevice::sole()->user_id)->toBe($user->id);
    $this->withToken($otherToken)->postJson(APP_API.'/devices', $body)->assertOk();
    expect(AppDevice::sole()->user_id)->toBe($other->id);

    $this->withToken($otherToken)->deleteJson(APP_API.'/devices/'.rawurlencode('ExponentPushToken[abc]'))->assertNoContent();
    expect(AppDevice::count())->toBe(0);
});

it('keeps devices on log out and removes them with the account', function () {
    [$user, $token] = appUser(['password' => 'secret-123']);
    AppDevice::create(['user_id' => $user->id, 'token' => 'ExponentPushToken[a]', 'provider' => 'expo', 'platform' => 'ios']);
    inboxRow($user);

    $this->withToken($token)->postJson(APP_API.'/auth/logout')->assertNoContent();
    expect(AppDevice::count())->toBe(1);

    $user->delete();
    expect(AppDevice::count())->toBe(0)->and(AppNotification::count())->toBe(0);
});

it('lists the inbox newest first with an unread filter and count', function () {
    [$user, $token] = appUser();
    $old = inboxRow($user, ['read_at' => now()]);
    $new = inboxRow($user, ['type' => 'hazard_alert', 'kind' => null]);
    inboxRow(User::factory()->create());

    $this->withToken($token)->getJson(APP_API.'/notifications')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $new->id)->assertJsonPath('data.0.read', false)
        ->assertJsonPath('data.1.id', $old->id)->assertJsonPath('data.1.read', true)
        ->assertJsonPath('data.1.link.screen', 'route')->assertJsonPath('data.1.link.id', 1)
        ->assertJsonPath('meta.unread_count', 1)->assertJsonPath('meta.total', 2);
    $this->withToken($token)->getJson(APP_API.'/notifications?unread=1')->assertOk()->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson(APP_API.'/notifications/unread-count')->assertOk()->assertExactJson(['unread_count' => 1]);
});

it('marks read, marks all read and deletes only own notifications', function () {
    [$user, $token] = appUser();
    $mine = inboxRow($user);
    $second = inboxRow($user);
    $theirs = inboxRow(User::factory()->create());

    $this->withToken($token)->postJson(APP_API."/notifications/{$theirs->id}/read")->assertNotFound();
    $this->withToken($token)->deleteJson(APP_API."/notifications/{$theirs->id}")->assertNotFound();
    $this->withToken($token)->postJson(APP_API."/notifications/{$mine->id}/read")->assertOk()->assertJsonPath('data.read', true);
    expect($mine->fresh()->read_at)->not->toBeNull()->and($theirs->fresh()->read_at)->toBeNull();

    $this->withToken($token)->postJson(APP_API.'/notifications/read-all')->assertOk()->assertJsonPath('updated', 1);
    expect($second->fresh()->read_at)->not->toBeNull()->and($theirs->fresh()->read_at)->toBeNull();

    $this->withToken($token)->deleteJson(APP_API."/notifications/{$mine->id}")->assertNoContent();
    expect(AppNotification::find($mine->id))->toBeNull()->and(AppNotification::find($theirs->id))->not->toBeNull();
});

it('reads and updates notification preferences', function () {
    [$user, $token] = appUser();

    $this->withToken($token)->getJson(APP_API.'/notification-preferences?lang=en')->assertOk()
        ->assertJsonPath('data.email', true)
        ->assertJsonPath('data.push.hazard_alert', true)
        ->assertJsonPath('data.types.0', ['type' => 'hazard_alert', 'label' => 'Alerts on saved routes', 'push' => true]);

    $this->withToken($token)->putJson(APP_API.'/notification-preferences', ['email' => false, 'push' => ['hazard_alert' => false, 'event_reminder' => true]])
        ->assertOk()->assertJsonPath('data.email', false)->assertJsonPath('data.push.hazard_alert', false)->assertJsonPath('data.push.event_reminder', true);
    expect($user->fresh()->email_notifications)->toBeFalsy()
        ->and(NotificationPreference::where('user_id', $user->id)->where('type', 'hazard_alert')->value('push'))->toBeFalse();

    $this->withToken($token)->putJson(APP_API.'/notification-preferences', ['push' => ['unknown' => false]])->assertUnprocessable();
    $this->withToken($token)->putJson(APP_API.'/notification-preferences', ['push' => ['hazard_alert' => 'maybe']])->assertUnprocessable();
});

it('documents the notifications endpoints in the OpenAPI spec', function () {
    $this->get('/docs/api.json')->assertOk()->assertJsonStructure(['paths' => [
        '/devices', '/devices/{token}', '/notifications', '/notifications/unread-count', '/notifications/read-all',
        '/notifications/{notification}/read', '/notifications/{notification}', '/notification-preferences',
    ]]);
});
