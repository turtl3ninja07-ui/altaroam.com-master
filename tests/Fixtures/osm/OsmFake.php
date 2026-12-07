<?php

namespace Tests\Fixtures\osm;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Http::fake for the Overpass API: answers each pipeline query with the matching
 * fixture (tests/Fixtures/osm/*.json). Never lets a request reach the network.
 */
class OsmFake
{
    /** @var list<string> Overpass QL of every faked request */
    public static array $queries = [];

    /** @var array<string, array> fixture name => replacement elements */
    private static array $overrides = [];

    /** Disables the Overpass cache and pauses, then fakes all HTTP. $overrides: fixture name => elements. */
    public static function install(array $overrides = []): void
    {
        self::$queries = [];
        self::$overrides = $overrides;
        config([
            'services.overpass.cache_store' => 'array',
            'services.overpass.cache_ttl' => 0,
            'services.overpass.min_interval' => 0,
            'services.overpass.backoff' => 0,
            'services.overpass.url' => 'https://overpass.test/api/interpreter',
            'services.overpass.fallback_urls' => [],
        ]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $query = (string) ($request->data()['data'] ?? '');
            self::$queries[] = $query;
            $name = self::fixtureFor($query);

            return Http::response(array_key_exists($name, self::$overrides)
                ? self::wrap(self::$overrides[$name])
                : self::fixture($name));
        });
    }

    /** Changes what later requests return (e.g. data that disappeared from OSM). */
    public static function override(string $fixture, array $elements): void
    {
        self::$overrides[$fixture] = $elements;
    }

    public static function fixtureFor(string $query): string
    {
        return match (true) {
            str_contains($query, 'mountain_range') => 'mountains',
            str_contains($query, '"amenity"="shelter"') => 'huts',
            str_contains($query, 'drinking_water') => 'water',
            str_contains($query, 'viewpoint') => 'pois',
            str_contains($query, '"place"~') => 'places',
            str_contains($query, 'protected_area') => 'protected_list',
            str_contains($query, '"route"~') => 'trails_list',
            str_contains($query, 'rel(id:9') => 'trails_geom',
            str_contains($query, 'out meta geom') => 'protected_geom',
            default => 'empty',
        };
    }

    public static function fixture(string $name): array
    {
        $path = __DIR__."/{$name}.json";

        return is_file($path) ? json_decode((string) file_get_contents($path), true) : self::wrap([]);
    }

    /** Elements of a fixture (to build variations). */
    public static function elements(string $name): array
    {
        return self::fixture($name)['elements'];
    }

    public static function wrap(array $elements): array
    {
        return ['version' => 0.6, 'generator' => 'Overpass API (fake)', 'elements' => array_values($elements)];
    }

    public static function gpx(): string
    {
        return (string) file_get_contents(__DIR__.'/track.gpx');
    }
}
