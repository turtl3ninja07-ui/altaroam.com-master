<?php

use App\Models\RouteCollection;
use App\Models\RouteRegion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/AppApiHelpers.php';
require_once __DIR__.'/../Discovery/DiscoveryFixtures.php';

beforeEach(function () {
    Cache::flush();
    Storage::fake('uploads');

    $this->region = RouteRegion::create([
        'name' => 'Όλυμπος', 'slug' => 'olympos', 'intro' => 'Το ψηλότερο βουνό της Ελλάδας.',
        'faq' => "Χρειάζομαι οδηγό;\nΌχι για τα σηματοδοτημένα μονοπάτια.",
    ]);
    $this->region->setTranslation('en', 'name', 'Olympus');
    $this->child = RouteRegion::create(['name' => 'Λιτόχωρο', 'slug' => 'litochoro', 'parent_id' => $this->region->id]);
    RouteRegion::create(['name' => 'Κενή', 'slug' => 'keni']);

    $this->short = discoveryRoute(8301, 'enipeas', 40.10, 22.39, ['distance_km' => 4.5], gpx: true);
    $this->long = discoveryRoute(8302, 'mytikas', 40.08, 22.35, ['distance_km' => 18]);
    $this->draft = discoveryRoute(8303, 'draft-olympos', 40.08, 22.35, ['status' => 'draft']);
    $this->short->regions()->attach($this->region);
    $this->draft->regions()->attach($this->region);
    $this->long->regions()->attach($this->child);
    discoveryRefuge('spilios-agapitos', 40.09, 22.36);
});

it('lists regions with routes and shows a region page with its sub-regions', function () {
    $regions = collect($this->getJson(APP_API.'/regions?lang=en')->assertOk()->assertJsonCount(2, 'data')->json('data'))->keyBy('slug');
    expect($regions['olympos']['name'])->toBe('Olympus')->and($regions['olympos']['routes_count'])->toBe(1);

    $data = $this->getJson(APP_API.'/regions/olympos')->assertOk()
        ->assertJsonPath('data.routes_count', 2)
        ->assertJsonPath('data.intro.plain', 'Το ψηλότερο βουνό της Ελλάδας.')
        ->assertJsonPath('data.faq.0.q', 'Χρειάζομαι οδηγό;')
        ->assertJsonPath('data.children.0.slug', 'litochoro')
        ->assertJsonPath('data.refuges.0.slug', 'spilios-agapitos')
        ->json('data');
    expect(collect($data['routes'])->pluck('id')->sort()->values()->all())->toBe([8301, 8302]);

    $this->getJson(APP_API.'/regions/'.$this->region->id)->assertOk()->assertJsonPath('data.slug', 'olympos');
    $this->getJson(APP_API.'/regions/keni')->assertNotFound();
    $this->getJson(APP_API.'/regions/nowhere')->assertNotFound();
});

it('serves a region map and paginated region routes', function () {
    $map = $this->getJson(APP_API.'/regions/olympos/map')->assertOk()->assertJsonPath('type', 'FeatureCollection')->json('features');
    expect(collect($map)->pluck('properties.kind')->all())->toContain('track', 'start', 'refuge');

    $this->getJson(APP_API.'/regions/olympos/routes?per_page=1')->assertOk()
        ->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
});

it('lists collections and shows a curated one with its routes in order', function () {
    $curated = RouteCollection::create(['title' => 'Οι αγαπημένες μας', 'slug' => 'favourites', 'status' => 'published', 'description' => 'Επιλογή της ομάδας.']);
    $curated->routes()->attach([8302 => ['position' => 0], 8303 => ['position' => 1], 8301 => ['position' => 2]]);
    RouteCollection::create(['title' => 'Κρυφή', 'slug' => 'hidden', 'status' => 'draft']);

    $list = collect($this->getJson(APP_API.'/collections')->assertOk()->json('data'))->keyBy('slug');
    expect($list)->toHaveKey('favourites')->not->toHaveKey('hidden')
        ->and($list['favourites']['type'])->toBe('curated')
        ->and($list['favourites']['routes_count'])->toBe(3);

    $this->getJson(APP_API.'/collections/favourites')->assertOk()
        ->assertJsonPath('data.title', 'Οι αγαπημένες μας')
        ->assertJsonPath('data.routes.0.id', 8302)
        ->assertJsonPath('data.routes.1.id', 8301);
    $this->getJson(APP_API.'/collections/favourites/routes?per_page=1&page=2')->assertOk()
        ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', 8301);
    $this->getJson(APP_API.'/collections/hidden')->assertNotFound();
});
