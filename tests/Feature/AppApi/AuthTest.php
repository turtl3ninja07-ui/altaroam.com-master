<?php

use App\Http\Resources\App\UserResource;
use App\Models\User;

require_once __DIR__.'/AppApiHelpers.php';

it('signs up, returns a token and the private profile', function () {
    $response = $this->postJson(APP_API.'/auth/register', ['username' => 'maria', 'email' => 'Maria@Example.com', 'password' => 'secret-123', 'device_name' => 'iPhone'])
        ->assertCreated()->assertJsonPath('token_type', 'Bearer')->assertJsonPath('user.email', 'maria@example.com');

    $this->withToken($response->json('token'))->getJson(APP_API.'/me')->assertOk()
        ->assertJsonPath('data.username', 'maria')->assertJsonPath('data.role', 'member');
});

it('logs in with username or email and logs out only this device', function () {
    $user = User::factory()->create(['username' => 'nikos', 'email' => 'nikos@example.com', 'password' => 'secret-123']);

    $this->postJson(APP_API.'/auth/login', ['login' => 'nikos', 'password' => 'wrong', 'device_name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('login');
    $phone = $this->postJson(APP_API.'/auth/login', ['login' => 'nikos@example.com', 'password' => 'secret-123', 'device_name' => 'phone'])->assertOk()->json('token');
    $tablet = $this->postJson(APP_API.'/auth/login', ['login' => 'nikos', 'password' => 'secret-123', 'device_name' => 'tablet'])->assertOk()->json('token');

    $this->withToken($phone)->postJson(APP_API.'/auth/logout')->assertNoContent();

    expect($user->tokens()->pluck('name')->all())->toBe(['tablet']);
});

it('answers in the requested language and requires a token', function () {
    $this->getJson(APP_API.'/me')->assertUnauthorized();
    $this->postJson(APP_API.'/auth/forgot-password?lang=en', ['email' => 'nobody@example.com'])->assertStatus(202)->assertHeader('Content-Language', 'en');
    $this->postJson(APP_API.'/auth/forgot-password', ['email' => 'nobody@example.com'], ['Accept-Language' => 'el-GR,el;q=0.9'])->assertStatus(202)->assertHeader('Content-Language', 'el');
});

it('deletes the account with the password', function () {
    $user = User::factory()->create(['password' => 'secret-123']);
    $token = $user->createToken('phone')->plainTextToken;

    $this->withToken($token)->deleteJson(APP_API.'/me', ['password' => 'nope'])->assertUnprocessable();
    $this->withToken($token)->deleteJson(APP_API.'/me', ['password' => 'secret-123'])->assertNoContent();

    expect(User::find($user->id))->toBeNull();
});

it('hides private fields of other users', function () {
    $other = User::factory()->create();

    expect((new UserResource($other))->toArray(request()))->not->toHaveKey('email');
});

it('publishes OpenAPI docs for the app API', function () {
    $this->get('/docs/api.json')->assertOk()->assertJsonPath('info.version', '1.0.0')
        ->assertJsonStructure(['paths' => ['/auth/login', '/me']]);
});
