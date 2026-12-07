<?php

use App\Models\RouteRegion;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/DiscoveryFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    $region = RouteRegion::create(['name' => 'Πίνδος', 'slug' => 'pindos', 'intro' => 'Άγρια βουνά.']);
    RouteRegion::create(['name' => 'Χωρίς διαδρομές', 'slug' => 'empty-region']);
    discoveryRoute(7401, 'pindos-walk', 39.9, 20.9, ['title' => 'Βόλτα', 'gpx_max_ele' => 600, 'distance_km' => 5, 'ascent_m' => 100])
        ->regions()->attach($region);
});

it('lists region pages, collections and the discovery pages in the sitemap', function () {
    $index = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($index)->toContain(url('sitemaps/regions.xml'))->toContain(url('sitemaps/collections.xml'));

    $regions = $this->get('/sitemaps/regions.xml')->assertOk()->getContent();
    expect($regions)->toContain(url('route-region/pindos'))
        ->toContain(url('en/regions/pindos'))
        ->not->toContain('empty-region');

    $collections = $this->get('/sitemaps/collections.xml')->assertOk()->getContent();
    expect($collections)->toContain(url('collections/family-short'))
        ->toContain(url('en/collections/winter-low-elevation'))
        ->not->toContain('collections/autumn-forests');   // no matching routes

    $pages = $this->get('/sitemaps/pages.xml')->assertOk()->getContent();
    expect($pages)->toContain(url('perioxes'))->toContain(url('collections'))->toContain(url('nearby'))->toContain(url('trips/plan'));
});

it('describes regions, collections and the discovery tools in llms.txt', function () {
    $llms = $this->get('/llms.txt')->assertOk()->getContent();

    expect($llms)->toContain('## Hiking regions')
        ->toContain('[Πίνδος]('.url('route-region/pindos').')')
        ->toContain('## Seasonal route collections')
        ->toContain('[Trip planner]('.url('trips/plan').')');

    expect($this->get('/llms-full.txt')->assertOk()->getContent())->toContain('Άγρια βουνά.');
});

it('gives region and collection pages a breadcrumb under their listing', function () {
    $html = $this->get('/route-region/pindos')->assertOk()->getContent();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $crumbs = collect(json_decode($m[1], true)['@graph'])->firstWhere('@type', 'BreadcrumbList')['itemListElement'];

    expect(collect($crumbs)->pluck('name')->all())->toBe(['Αρχική', 'Περιοχές', 'Πεζοπορία: Πίνδος']);
});
