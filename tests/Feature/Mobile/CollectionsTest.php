<?php

require_once __DIR__.'/MobileTestHelpers.php';
require_once __DIR__.'/../Discovery/DiscoveryFixtures.php';

use App\Models\RouteCollection;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    config(['mobile.site_url' => 'https://altaroam.com']);
    discoveryRoute(7301, 'paralia', 37.9, 23.9, ['title' => 'Βόλτα στην ακτή', 'gpx_max_ele' => 220, 'difficulty' => 'easy', 'distance_km' => 5, 'ascent_m' => 120]);
    RouteCollection::create(['title' => 'Επιλογές', 'slug' => 'epiloges', 'status' => 'published']);
});

it('keeps the legacy collections payload unless seasonal ones are asked for', function () {
    $plain = $this->getJson(MOBILE_BASE.'/collections', mobileHeaders())->assertOk();

    expect($plain->json('items'))->toHaveCount(1)
        ->and(array_keys($plain->json('items.0')))->toBe(['id', 'title', 'description', 'type', 'image', 'route_ids']);

    $items = collect($this->getJson(MOBILE_BASE.'/collections?include=seasonal', mobileHeaders())->assertOk()->json('items'));
    $winter = $items->firstWhere('slug', 'winter-low-elevation');

    expect($items->first()['title'])->toBe('Επιλογές')
        ->and($items->where('type', 'seasonal'))->toHaveCount(count(config('collections')))
        ->and($winter['id'])->toBeLessThan(0)
        ->and($winter['route_ids'])->toBe([7301])
        ->and($winter['months'])->toBe([12, 1, 2]);
});
