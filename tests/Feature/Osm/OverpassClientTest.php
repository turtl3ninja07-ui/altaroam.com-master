<?php

use App\Services\Osm\OverpassClient;
use App\Services\Osm\OverpassException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    config([
        'services.overpass.url' => 'https://overpass.test/api/interpreter',
        'services.overpass.fallback_urls' => ['https://mirror.test/api/interpreter'],
        'services.overpass.user_agent' => 'AltaRoam/1.0 (+https://altaroam.test)',
        'services.overpass.cache_store' => 'array',
        'services.overpass.cache_ttl' => 3600,
        'services.overpass.retries' => 2,
        'services.overpass.backoff' => 5,
        'services.overpass.min_interval' => 0,
    ]);
});

it('identifies itself, wraps the query and decodes the elements', function () {
    Http::fake(['overpass.test/*' => Http::response(['elements' => [['type' => 'node', 'id' => 1]]])]);

    $elements = (new OverpassClient)->elements('node(1);out;');

    expect($elements)->toBe([['type' => 'node', 'id' => 1]]);
    Http::assertSent(fn (Request $r) => $r->hasHeader('User-Agent', 'AltaRoam/1.0 (+https://altaroam.test)')
        && $r['data'] === '[out:json][timeout:150];node(1);out;');
});

it('uses APP_URL in the default user agent', function () {
    expect((string) config('services.overpass.user_agent'))->toContain('AltaRoam');
    $default = require config_path('services.php');
    expect($default['overpass']['user_agent'])->toContain('AltaRoam')->toContain(rtrim((string) env('APP_URL', 'https://altaroam.com'), '/'));
});

it('retries with backoff on 429 and 504, honouring Retry-After', function () {
    Http::fake(['overpass.test/*' => Http::sequence()
        ->push('Too Many Requests', 429, ['Retry-After' => '7'])
        ->push('Gateway Timeout', 504)
        ->push(['elements' => []])]);

    expect((new OverpassClient)->elements('node(1);out;'))->toBe([]);

    Http::assertSentCount(3);
    Sleep::assertSlept(fn ($duration) => (int) $duration->totalSeconds === 7, 1);  // Retry-After
    Sleep::assertSlept(fn ($duration) => (int) $duration->totalSeconds === 10, 1); // 5 s × 2¹
});

it('falls back to the next endpoint and fails cleanly when all are down', function () {
    Http::fake([
        'overpass.test/*' => Http::response('busy', 504),
        'mirror.test/*' => Http::sequence()->push(['elements' => [['type' => 'way', 'id' => 2]]])->push('busy', 503)->push('busy', 503)->push('busy', 503),
    ]);
    $client = new OverpassClient;

    expect($client->elements('way(2);out;'))->toBe([['type' => 'way', 'id' => 2]]);
    Http::assertSentCount(4); // 3 attempts on the primary, 1 on the mirror

    config(['services.overpass.cache_ttl' => 0]);
    expect(fn () => (new OverpassClient)->elements('way(3);out;'))->toThrow(OverpassException::class);
});

it('does not retry client errors', function () {
    Http::fake(['overpass.test/*' => Http::response('parse error: Unknown type "nod"', 400), 'mirror.test/*' => Http::response('parse error', 400)]);

    expect(fn () => (new OverpassClient)->elements('nod(1);out;'))->toThrow(OverpassException::class, 'HTTP 400');
    Http::assertSentCount(2);
});

it('treats Overpass runtime errors in a 200 response as retryable', function () {
    Http::fake(['overpass.test/*' => Http::sequence()
        ->push(['elements' => [], 'remark' => 'runtime error: Query timed out in "query" at line 1 after 150 seconds.'])
        ->push(['elements' => [['type' => 'node', 'id' => 5]]])]);

    expect((new OverpassClient)->elements('node(5);out;'))->toHaveCount(1);
    Http::assertSentCount(2);
});

it('caches responses per query', function () {
    Http::fake(['overpass.test/*' => Http::response(['elements' => [['type' => 'node', 'id' => 1]]])]);

    (new OverpassClient)->elements('node(1);out;');
    (new OverpassClient)->elements('node(1);out;');
    Http::assertSentCount(1);

    (new OverpassClient)->elements('node(2);out;');
    (new OverpassClient)->elements('node(1);out;', fresh: true);
    Http::assertSentCount(3);
});

it('waits between consecutive requests', function () {
    config(['services.overpass.min_interval' => 2, 'services.overpass.cache_ttl' => 0]);
    Http::fake(['overpass.test/*' => Http::response(['elements' => []])]);

    (new ReflectionProperty(OverpassClient::class, 'lastRequestAt'))->setValue(null, 0.0);
    $client = new OverpassClient;
    $client->elements('node(1);out;');
    $client->elements('node(2);out;');

    Sleep::assertSlept(fn ($duration) => $duration->totalMilliseconds > 1000, 1);
});
