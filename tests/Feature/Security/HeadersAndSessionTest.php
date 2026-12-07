<?php

use App\Http\Middleware\SecurityHeaders;
use App\Mobile\MobileAuth;
use App\Models\Favorite;
use App\Models\Route;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
});

it('sends baseline security headers on pages, JSON and the mobile API', function (string $url) {
    $response = $this->get($url);

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()')->toContain('geolocation=(self)');
})->with(['/', '/contact', '/robots.txt', '/wp-json/altaroam-mobile/v1/status']);

it('sends a report-only CSP that allows the map, analytics and embeds', function () {
    $csp = $this->get('/')->headers->get('Content-Security-Policy-Report-Only');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'self'")
        ->toContain("object-src 'none'")
        ->toContain("worker-src 'self' blob:")
        ->toContain('https://tiles.openfreemap.org')
        ->toContain('https://s3.amazonaws.com')
        ->toContain('script-src \'self\' \'unsafe-inline\' \'unsafe-eval\' https://detabunseki.com')
        ->toContain('https://www.wikiloc.com');
    expect(SecurityHeaders::csp())->toContain('connect-src \'self\' https://tiles.openfreemap.org https://s3.amazonaws.com https://detabunseki.com');
    // Not on JSON
    Route::forceCreate(['title' => 'R', 'slug' => 'r', 'status' => 'published']);
    expect($this->getJson('/routes/r/map.json')->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

it('only sends HSTS and COOP over https', function () {
    $headers = $this->get('/')->headers;
    expect($headers->has('Strict-Transport-Security'))->toBeFalse()->and($headers->has('Cross-Origin-Opener-Policy'))->toBeFalse();
    expect($this->get('https://localhost/')->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin-allow-popups');
});

it('uses httponly, samesite session cookies that are secure on https', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax');

    $config = require config_path('session.php');
    expect($config)->toHaveKey('secure');
    $source = file_get_contents(config_path('session.php'));
    expect($source)->toContain("env('SESSION_SECURE_COOKIE', str_starts_with((string) env('APP_URL', ''), 'https://'))");
});

it('keeps the mobile API CORS allow-list strict', function () {
    $base = '/wp-json/altaroam-mobile/v1/status';
    $this->get($base, ['Origin' => 'https://app.altaroam.com'])->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://app.altaroam.com')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    $evil = $this->get($base, ['Origin' => 'https://evil.example']);
    $evil->assertForbidden();
    expect($evil->headers->has('Access-Control-Allow-Origin'))->toBeFalse();

    $this->call('OPTIONS', $base, server: ['HTTP_ORIGIN' => 'https://evil.example'])->assertForbidden();
});

it('scopes mobile tokens to their own user data', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $route = Route::forceCreate(['title' => 'R', 'slug' => 'r', 'status' => 'published']);
    $token = MobileAuth::issue($alice)['token'];

    $this->postJson('/wp-json/altaroam-mobile/v1/favorites', ['ids' => [$route->id]], ['Authorization' => "Bearer {$token}"])->assertOk();
    expect(Favorite::where('user_id', $alice->id)->count())->toBe(1)
        ->and(Favorite::where('user_id', $bob->id)->count())->toBe(0);
    $this->getJson('/wp-json/altaroam-mobile/v1/me/state', ['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();
});
