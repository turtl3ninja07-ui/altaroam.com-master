<?php

use App\Models\ProtectedArea;
use App\Models\RefugeRegion;
use App\Models\RouteRegion;
use App\Models\User;
use App\Support\Discovery\RegionPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/DiscoveryFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');

    $this->region = RouteRegion::create([
        'name' => 'Όλυμπος', 'slug' => 'olympos',
        'intro' => 'Το ψηλότερο βουνό της Ελλάδας.', 'best_season' => 'Ιούνιος έως Οκτώβριος.',
        'getting_there' => 'Από το Λιτόχωρο.', 'faq' => "Χρειάζομαι οδηγό;\nΌχι για τα σηματοδοτημένα μονοπάτια.\n\nΥπάρχει νερό;\nΣτα καταφύγια.",
    ]);
    $this->region->setTranslation('en', 'name', 'Olympus');
    $this->region->setTranslation('en', 'intro', 'The highest mountain in Greece.');
    $this->empty = RouteRegion::create(['name' => 'Κενή', 'slug' => 'keni']);

    $this->short = discoveryRoute(7101, 'enipeas', 40.10, 22.39, ['distance_km' => 4.5, 'difficulty' => 'easy'], gpx: true);
    $this->long = discoveryRoute(7102, 'mytikas', 40.08, 22.35, ['distance_km' => 18, 'difficulty' => 'hard']);
    $draft = discoveryRoute(7103, 'draft-olympos', 40.08, 22.35, ['status' => 'draft']);
    foreach ([$this->short, $this->long, $draft] as $route) {
        $route->regions()->attach($this->region);
    }

    discoveryRefuge('spilios-agapitos', 40.09, 22.36);                    // near a start
    $refugeRegion = RefugeRegion::create(['name' => 'Όλυμπος', 'slug' => 'olympos-katafygia']);
    discoveryRefuge('christakis', null, null, ['refuge_region_id' => $refugeRegion->id]); // by region name
    discoveryRefuge('crete-hut', 35.3, 24.9);

    $area = ProtectedArea::create(['name' => 'Εθνικός Δρυμός Ολύμπου', 'name_en' => 'Olympus National Park', 'kind' => 'national_park', 'osm_type' => 'relation', 'osm_id' => 1, 'min_lat' => 40, 'min_lng' => 22.2, 'max_lat' => 40.2, 'max_lng' => 22.5]);
    DB::table('protected_area_route')->insert(['protected_area_id' => $area->id, 'route_id' => $this->long->id, 'matched_by' => 'track']);
});

it('lists regions with published routes', function () {
    $this->get('/perioxes')->assertOk()
        ->assertSee('Πεζοπορία: Όλυμπος')
        ->assertSee('/route-region/olympos', false)
        ->assertDontSee('Κενή');
    $this->get('/en/regions')->assertOk()->assertSee('Hiking in Olympus');
});

it('renders a region landing page with routes, refuges, protected areas, FAQ and JSON-LD', function () {
    $response = $this->get('/route-region/olympos')->assertOk()
        ->assertSee('Πεζοπορία: Όλυμπος')
        ->assertSee('Το ψηλότερο βουνό της Ελλάδας.')
        ->assertSee('Ιούνιος έως Οκτώβριος.')
        ->assertSee('Από το Λιτόχωρο.')
        ->assertSee('Διαδρομή enipeas')
        ->assertSee('Διαδρομή mytikas')
        ->assertDontSee('Διαδρομή draft-olympos')
        ->assertSee('Καταφύγιο spilios-agapitos')
        ->assertSee('Καταφύγιο christakis')
        ->assertDontSee('Καταφύγιο crete-hut')
        ->assertSee('Εθνικός Δρυμός Ολύμπου')
        ->assertSee('Χρειάζομαι οδηγό;')
        ->assertSee('map.json', false);

    $html = $response->getContent();
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);
    $types = collect($blocks[1])->flatMap(fn ($json) => json_decode($json, true)['@graph'] ?? [json_decode($json, true)])->pluck('@type');
    expect($types)->toContain('FAQPage', 'TouristDestination', 'ItemList', 'BreadcrumbList');

    $faq = collect($blocks[1])->flatMap(fn ($json) => json_decode($json, true)['@graph'] ?? [])->firstWhere('@type', 'FAQPage');
    expect(collect($faq['mainEntity'])->pluck('name')->all())->toContain('Χρειάζομαι οδηγό;', 'Υπάρχει νερό;', 'Πόσες πεζοπορικές διαδρομές υπάρχουν στην περιοχή Όλυμπος;');
});

it('serves the English landing page under /en/regions', function () {
    $this->get('/en/regions/olympos')->assertOk()
        ->assertSee('Hiking in Olympus')
        ->assertSee('The highest mountain in Greece.')
        ->assertSee('How many hiking routes are there in Olympus?');
});

it('404s for unknown regions and regions without routes or intro', function () {
    $this->get('/route-region/nope')->assertNotFound();
    $this->get('/route-region/keni')->assertNotFound();
});

it('serves the region map as GeoJSON with tracks, starts and refuges', function () {
    $kinds = collect($this->getJson('/route-region/olympos/map.json')->assertOk()->json('features'))->pluck('properties.kind');

    expect($kinds->countBy()->all())->toMatchArray(['track' => 1, 'start' => 2, 'refuge' => 1]);
});

it('parses the editor FAQ blocks', function () {
    expect(RegionPage::parseFaq("Q1?\nA1 line one\nline two\n\n\nQ2?\nA2\n\nlonely"))->toBe([
        ['q' => 'Q1?', 'a' => 'A1 line one line two'],
        ['q' => 'Q2?', 'a' => 'A2'],
    ]);
});

it('lets editors edit the landing-page copy in both languages', function () {
    $this->actingAs(User::factory()->create(['role' => 'editor']));

    $this->get(route('admin.route-regions.edit', $this->region->id))->assertOk()->assertSee('Σελίδα περιοχής');
    $this->put(route('admin.route-regions.update', $this->region->id), [
        'name' => 'Όλυμπος', 'slug' => 'olympos', 'sort' => 1,
        'intro' => 'Νέα εισαγωγή.', 'best_season' => 'Καλοκαίρι.', 'faq' => "Ε;\nΑ.",
        'tr' => ['en' => ['name' => 'Mount Olympus', 'intro' => 'New intro.', 'best_season' => 'Summer.']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $region = $this->region->fresh();
    expect($region->intro)->toBe('Νέα εισαγωγή.')
        ->and($region->tr('intro', 'en'))->toBe('New intro.')
        ->and($region->tr('best_season', 'en'))->toBe('Summer.');
    $this->get('/en/regions/olympos')->assertSee('New intro.')->assertSee('Hiking in Mount Olympus');
});

it('links the legacy route-region URL to the landing page instead of redirecting', function () {
    $this->get('/route-region/olympos')->assertOk();
});
