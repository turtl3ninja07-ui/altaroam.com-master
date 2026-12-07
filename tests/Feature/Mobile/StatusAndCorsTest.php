<?php

require_once __DIR__.'/MobileTestHelpers.php';

use App\Mobile\SnapshotGenerator;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    config(['mobile.site_url' => 'https://altaroam.com']);
});

it('returns the legacy status payload with the same keys, order and values', function () {
    $fixture = mobileFixture('status.json');
    Storage::disk('uploads')->put('altaroam-mobile/routes.json', '{}');

    $response = $this->getJson(MOBILE_BASE.'/status?_ar=123', mobileHeaders());

    $response->assertOk()->assertHeader('Content-Type', 'application/json; charset=UTF-8');
    $json = $response->json();
    expect(array_keys($json))->toBe(array_keys($fixture));
    foreach (['ok', 'version', 'auth_available', 'route_submission_available', 'site', 'route_post_type', 'acf_available', 'snapshot_url', 'script_url', 'content_url', 'content_script_url'] as $key) {
        expect($json[$key])->toBe($fixture[$key]);
    }
    expect($json['snapshot_ready'])->toBeTrue()
        ->and($json['script_ready'])->toBeFalse()
        ->and($json['time'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/');
    // wp_json_encode defaults: escaped slashes
    expect($response->getContent())->toContain('"site":"https:\/\/altaroam.com\/"');
});

it('answers the CORS preflight for PUT/DELETE from the app origin', function (string $path, string $method) {
    $response = $this->call('OPTIONS', MOBILE_BASE.$path, server: [
        'HTTP_ORIGIN' => MOBILE_ORIGIN,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,x-altaroam-token',
    ]);

    $response->assertStatus(204)
        ->assertHeader('Access-Control-Allow-Origin', MOBILE_ORIGIN)
        ->assertHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-AltaRoam-Token')
        ->assertHeader('Access-Control-Allow-Credentials', 'true')
        ->assertHeader('Access-Control-Max-Age', '600');
    expect($response->headers->get('Access-Control-Allow-Methods'))->toContain('PUT')->toContain('DELETE')
        ->and($response->headers->get('Vary'))->toContain('Origin');
})->with([
    ['/me/draft', 'PUT'],
    ['/me/completed', 'DELETE'],
    ['/me/notes', 'DELETE'],
]);

it('allows the dev origin', function () {
    $this->getJson(MOBILE_BASE.'/status', ['Origin' => 'http://terminal.local:4173'])
        ->assertOk()->assertHeader('Access-Control-Allow-Origin', 'http://terminal.local:4173');
});

it('rejects other origins with 403, preflight included', function () {
    $response = $this->getJson(MOBILE_BASE.'/status', ['Origin' => 'https://altaroam.com']);
    mobileError($response, 403, 'altaroam_origin_forbidden');
    expect($response->headers->has('Access-Control-Allow-Origin'))->toBeFalse();

    $preflight = $this->call('OPTIONS', MOBILE_BASE.'/me/draft', server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'PUT']);
    mobileError($preflight, 403, 'altaroam_origin_forbidden');
});

it('allows requests without an Origin header (server to server)', function () {
    $this->getJson(MOBILE_BASE.'/status')->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
});

it('sends the no-store headers on every namespace response', function () {
    $response = $this->getJson(MOBILE_BASE.'/status', mobileHeaders());

    expect($response->headers->get('Cache-Control'))->toBe('no-store, no-cache, must-revalidate, max-age=0')
        ->and($response->headers->get('Pragma'))->toBe('no-cache')
        ->and($response->headers->get('Expires'))->toBe('0')
        ->and($response->headers->get('X-Accel-Expires'))->toBe('0');
});

it('renders WP_Error shaped errors', function () {
    mobileError($this->getJson(MOBILE_BASE.'/does-not-exist', mobileHeaders()), 404, 'rest_no_route');
    // known path, wrong method → rest_no_route as well
    mobileError($this->getJson(MOBILE_BASE.'/routes/create', mobileHeaders()), 404, 'rest_no_route');
    mobileError($this->getJson(MOBILE_BASE.'/routes/123456', mobileHeaders()), 404, 'altaroam_route_not_found');
    mobileError($this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders()), 401, 'altaroam_auth_required');
    mobileError($this->call('POST', MOBILE_BASE.'/auth/login', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => MOBILE_ORIGIN], '{bad json'), 400, 'rest_invalid_json');

    $invalid = $this->getJson(MOBILE_BASE.'/routes?per_page=99', mobileHeaders());
    $invalid->assertStatus(400)->assertJsonPath('code', 'rest_invalid_param')->assertJsonPath('data.params.per_page', 'per_page must be less than or equal to 50');

    $body = $this->getJson(MOBILE_BASE.'/auth/me', mobileHeaders())->getContent();
    expect($body)->toBe(json_encode(['code' => 'altaroam_auth_required', 'message' => 'Χρειάζεται σύνδεση.', 'data' => ['status' => 401]]))
        ->and($body)->toContain('"message":"\\u03a7\\u03c1');
});

it('renders unexpected failures in the WP_Error shape', function () {
    $this->mock(SnapshotGenerator::class, fn ($mock) => $mock->shouldReceive('contentData')->andThrow(new RuntimeException('boom')));

    $response = $this->get(MOBILE_BASE.'/content', ['Origin' => MOBILE_ORIGIN]);
    mobileError($response, 500, 'internal_server_error');
    $response->assertHeader('Access-Control-Allow-Origin', MOBILE_ORIGIN);
});
