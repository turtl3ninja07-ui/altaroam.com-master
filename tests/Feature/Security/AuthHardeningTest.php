<?php

use App\Http\Controllers\Auth\AuthController;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->withoutVite();
});

function secUser(array $attributes = []): User
{
    return User::factory()->create(array_merge(['email' => 'hiker@example.com', 'password' => 'old-password-1', 'role' => 'member', 'locale' => 'el'], $attributes));
}

it('only follows same-site login redirects', function (Closure|string $target, bool $allowed) {
    secUser();
    $target = $target instanceof Closure ? $target() : $target;
    $response = $this->post(route('login'), ['log' => 'hiker@example.com', 'pwd' => 'old-password-1', 'redirect_to' => $target]);

    $allowed ? $response->assertRedirect($target) : $response->assertRedirect(route('dashboard'));
})->with([
    'local path' => ['/diadromes', true],
    'same origin' => [fn () => url('/routes/x'), true],
    'protocol-relative' => ['//evil.example/x', false],
    'backslash' => ['/\\evil.example', false],
    'lookalike host' => [fn () => url('/').'.evil.example/', false],
    'userinfo' => [fn () => str_replace('://', '://'.parse_url(url('/'), PHP_URL_HOST).'@', 'http://evil.example/'), false],
    'javascript' => ['javascript:alert(1)', false],
    'other host' => ['https://evil.example/', false],
]);

it('rejects unsafe redirect values in the helper', function () {
    expect(AuthController::safeRedirect(['/x']))->toBeNull()
        ->and(AuthController::safeRedirect("/x\r\nSet-Cookie: a=b"))->toBeNull()
        ->and(AuthController::safeRedirect('/ok?x=1'))->toBe('/ok?x=1');
});

it('answers unknown accounts and wrong passwords identically', function () {
    secUser();
    $unknown = $this->post(route('login'), ['log' => 'nobody@example.com', 'pwd' => 'whatever-1']);
    $wrong = $this->post(route('login'), ['log' => 'hiker@example.com', 'pwd' => 'whatever-1']);

    $unknown->assertSessionHasErrors(['log' => __('auth.failed')], null, 'login');
    $wrong->assertSessionHasErrors(['log' => __('auth.failed')], null, 'login');
});

it('throttles login attempts', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('login'), ['log' => 'x@example.com', 'pwd' => 'nope']);
    }
    $this->post(route('login'), ['log' => 'x@example.com', 'pwd' => 'nope'])->assertStatus(429);
});

it('shows the forgot-password page in both languages and links it from the login popup', function () {
    $this->get('/forgot-password')->assertOk()->assertSee(__('password_reset.request_title', [], 'el'))->assertSee('name="email"', false);
    $this->get('/en/forgot-password')->assertOk()->assertSee('Reset your password');
    $this->get('/')->assertSee(route('password.request'), false)->assertSee(__('password_reset.forgot_link', [], 'el'));
});

it('sends a bilingual reset link without revealing whether the account exists', function () {
    Notification::fake();
    $user = secUser(['locale' => 'en']);

    $known = $this->post(route('password.email'), ['email' => 'HIKER@example.com', 'locale' => 'en']);
    $unknown = $this->post(route('password.email'), ['email' => 'ghost@example.com', 'locale' => 'en']);

    $known->assertRedirect('/en/forgot-password')->assertSessionHas('password_status', __('password_reset.sent', [], 'en'));
    $unknown->assertRedirect('/en/forgot-password')->assertSessionHas('password_status', __('password_reset.sent', [], 'en'));

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Reset your AltaRoam password'
            && str_contains($mail->actionUrl, '/en/reset-password/'.$notification->token)
            && str_contains($mail->actionUrl, 'email=hiker%40example.com');
    });
    Notification::assertCount(1);
});

it('throttles reset-link requests', function () {
    Notification::fake();
    foreach (range(1, 5) as $i) {
        $this->post(route('password.email'), ['email' => "a{$i}@example.com"]);
    }
    $this->post(route('password.email'), ['email' => 'a9@example.com'])->assertStatus(429);
});

it('resets the password with a valid token, upgrades legacy hashes and ends other sessions', function () {
    config(['session.driver' => 'database']);
    $user = secUser();
    $user->forceFill(['password_legacy' => true])->save();
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $token = Password::createToken($user);

    $this->get("/reset-password/{$token}?email=hiker@example.com")->assertOk()->assertSee('value="hiker@example.com"', false);

    $this->post(route('password.update'), [
        'token' => $token, 'email' => 'hiker@example.com', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertRedirect(lroute('home', ['login' => 1], 'el'))->assertSessionHas('auth_status');

    $user->refresh();
    expect(Hash::check('new-password-1', $user->password))->toBeTrue()
        ->and($user->password_legacy)->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

    // The token is single use
    $this->post(route('password.update'), [
        'token' => $token, 'email' => 'hiker@example.com', 'password' => 'other-password-2', 'password_confirmation' => 'other-password-2',
    ])->assertSessionHasErrors('email');
});

it('rejects bad tokens and weak passwords', function () {
    $user = secUser();
    $this->from('/reset-password/'.str_repeat('a', 64))->post(route('password.update'), [
        'token' => str_repeat('a', 64), 'email' => 'hiker@example.com', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
    ])->assertSessionHasErrors('email');
    $this->post(route('password.update'), [
        'token' => Password::createToken($user), 'email' => 'hiker@example.com', 'password' => 'short', 'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');
    expect(Hash::check('old-password-1', $user->fresh()->password))->toBeTrue();
});
