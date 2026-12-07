<?php

require_once __DIR__.'/MobileTestHelpers.php';

use App\Mobile\MobileAuth;
use App\Models\MobileToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** WP 6.8+ "$wp$2y$…" hash: bcrypt over base64(HMAC-SHA384(password, 'wp-sha384')) */
function wordpressHash(string $password): string
{
    return '$wp'.password_hash(base64_encode(hash_hmac('sha384', $password, 'wp-sha384', true)), PASSWORD_BCRYPT);
}

function legacyUser(string $password = 'secret-pass'): User
{
    $user = mobileUser(['username' => 'hiker', 'email' => 'hiker@example.com', 'display_name' => 'Hiker', 'first_name' => 'Γιώργος']);
    DB::table('users')->where('id', $user->id)->update(['password' => wordpressHash($password), 'password_legacy' => true]);

    return $user->fresh();
}

it('logs in with an imported WordPress password hash, by username or email', function (string $login) {
    $user = legacyUser();

    $response = $this->postJson(MOBILE_BASE.'/auth/login', ['login' => $login, 'password' => 'secret-pass'], mobileHeaders());

    $response->assertOk();
    expect(array_keys($response->json()))->toBe(['token', 'expires_at', 'user'])
        ->and($response->json('token'))->toMatch('/^[A-Za-z0-9]{64}$/')
        ->and(array_keys($response->json('user')))->toBe(['id', 'display_name', 'first_name', 'email', 'avatar', 'route_count'])
        ->and($response->json('user.id'))->toBe($user->id)
        ->and($response->json('user.first_name'))->toBe('Γιώργος')
        ->and($response->json('user.route_count'))->toBe(0)
        ->and($response->json('expires_at'))->toBe(MobileToken::first()->expires_at->utc()->format(DATE_ATOM));

    // only the sha256 is stored, with a fixed 30-day expiry
    $row = MobileToken::first();
    expect($row->token_hash)->toBe(hash('sha256', $response->json('token')))
        ->and((int) round(now()->diffInDays($row->expires_at)))->toBe(30)
        ->and($user->fresh()->password_legacy)->toBeFalse();
})->with(['hiker', 'hiker@example.com']);

it('rejects bad credentials and rate limits after 5 failures', function () {
    legacyUser();
    for ($i = 0; $i < 5; $i++) {
        mobileError($this->postJson(MOBILE_BASE.'/auth/login', ['login' => 'hiker', 'password' => 'wrong'], mobileHeaders()), 401, 'altaroam_login_failed');
    }
    mobileError($this->postJson(MOBILE_BASE.'/auth/login', ['login' => 'hiker', 'password' => 'secret-pass'], mobileHeaders()), 429, 'altaroam_login_limited');
    mobileError($this->postJson(MOBILE_BASE.'/auth/login', ['login' => '', 'password' => 'x'], mobileHeaders()), 400, 'altaroam_login_missing');
});

it('authenticates with Bearer or X-AltaRoam-Token and logs out only the current token', function () {
    $user = mobileUser();
    $first = mobileToken($user);
    $second = mobileToken($user);

    $this->getJson(MOBILE_BASE.'/auth/me', ['Authorization' => 'Bearer '.$first])->assertOk()->assertJsonPath('user.id', $user->id);
    $this->getJson(MOBILE_BASE.'/auth/me', ['X-AltaRoam-Token' => $second])->assertOk()->assertJsonPath('user.id', $user->id);

    $this->postJson(MOBILE_BASE.'/auth/logout', [], mobileHeaders($first))->assertOk()->assertExactJson(['ok' => true]);
    mobileError($this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders($first)), 401, 'altaroam_auth_expired');
    $this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders($second))->assertOk();
});

it('rejects malformed and expired tokens', function () {
    $user = mobileUser();
    $token = mobileToken($user);

    mobileError($this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders('short')), 401, 'altaroam_auth_required');
    mobileError($this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders(str_repeat('a', 64))), 401, 'altaroam_auth_expired');

    $this->travel(31)->days();
    mobileError($this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders($token)), 401, 'altaroam_auth_expired');
});

it('keeps at most 5 tokens per user, purging expired ones and evicting the oldest', function () {
    $user = mobileUser();
    $tokens = [];
    for ($i = 0; $i < 5; $i++) {
        $tokens[] = mobileToken($user);
        $this->travel(1)->minutes();
    }
    expect(MobileToken::where('user_id', $user->id)->count())->toBe(5);

    $tokens[] = mobileToken($user);
    expect(MobileToken::where('user_id', $user->id)->count())->toBe(5)
        ->and(MobileToken::find(hash('sha256', $tokens[0])))->toBeNull()
        ->and(MobileToken::find(hash('sha256', $tokens[5])))->not->toBeNull();

    // expired entries are purged first
    MobileToken::where('token_hash', hash('sha256', $tokens[3]))->update(['expires_at' => now()->subMinute()]);
    mobileToken($user);
    expect(MobileToken::where('user_id', $user->id)->count())->toBe(5)
        ->and(MobileToken::find(hash('sha256', $tokens[3])))->toBeNull()
        ->and(MobileToken::find(hash('sha256', $tokens[1])))->not->toBeNull();
});

it('revokes every token of a user', function () {
    $user = mobileUser();
    mobileToken($user);
    mobileToken($user);
    MobileAuth::revokeAll($user->id);
    expect(MobileToken::where('user_id', $user->id)->count())->toBe(0);
});
