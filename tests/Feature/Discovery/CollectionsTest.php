<?php

use App\Models\Activity;
use App\Models\ProtectedArea;
use App\Models\RouteCollection;
use App\Models\User;
use App\Support\Discovery\Collections;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/DiscoveryFixtures.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');

    $this->forest = discoveryRoute(7201, 'oxies', 40.0, 21.0, ['title' => 'Το δάσος με τις οξιές', 'overview' => 'Μέσα σε δάσος από οξιές, καστανιές και έλατα.', 'gpx_max_ele' => 1500, 'difficulty' => 'moderate', 'distance_km' => 12]);
    $this->gorge = discoveryRoute(7202, 'vikos', 39.9, 20.7, ['title' => 'Φαράγγι του Βίκου', 'overview' => 'Το φαράγγι, το ποτάμι, η λίμνη και ο καταρράκτης.', 'gpx_max_ele' => 1100, 'difficulty' => 'hard', 'distance_km' => 14, 'ascent_m' => 900]);
    $this->low = discoveryRoute(7203, 'paralia', 37.9, 23.9, ['title' => 'Βόλτα στην ακτή', 'gpx_max_ele' => 220, 'difficulty' => 'easy', 'distance_km' => 5, 'ascent_m' => 120]);
    $this->spring = discoveryRoute(7204, 'anoixi', 38.5, 22.5, ['title' => 'Πλαγιά', 'season' => 'Άνοιξη – Φθινόπωρο', 'gpx_max_ele' => 1200, 'difficulty' => 'moderate', 'distance_km' => 10, 'ascent_m' => 600]);
    $this->draft = discoveryRoute(7205, 'draft-forest', 40.0, 21.0, ['title' => 'Δάσος (πρόχειρο)', 'status' => 'draft']);

    $area = ProtectedArea::create(['name' => 'Natura', 'kind' => 'protected_area', 'osm_type' => 'way', 'osm_id' => 9, 'min_lat' => 38, 'min_lng' => 22, 'max_lat' => 39, 'max_lng' => 23]);
    DB::table('protected_area_route')->insert(['protected_area_id' => $area->id, 'route_id' => $this->spring->id]);
});

it('builds the seasonal collections from the config rules', function () {
    $ids = Collections::seasonalIds();

    expect($ids['autumn-forests'])->toBe([7201])             // ≥ 6 forest words, no other-season-only "season"
        ->and($ids['summer-gorges-water'])->toBe([7202])     // ≥ 5 water/gorge words
        ->and($ids['winter-low-elevation'])->toBe([7203])    // ≤ 1000 m, easy/moderate
        ->and($ids['spring-flowers'])->toBe([7204])          // spring season + protected area + ≤ 1800 m
        ->and($ids['family-short'])->toBe([7203]);           // easy, ≤ 8 km, little ascent
});

it('matches keywords accent-insensitively at word starts and honours activities', function () {
    $facts = ['text' => Collections::normalize('Ανάβαση στο ΦΑΡΆΓΓΙ'), 'season' => '', 'max_ele' => null, 'distance' => null, 'ascent' => null, 'difficulty' => null, 'activities' => ['canyoning'], 'protected' => false];

    expect(Collections::matches($facts, ['keywords' => ['φαράγγ']]))->toBeTrue()
        ->and(Collections::matches($facts, ['keywords' => ['αράγγ']]))->toBeFalse()
        ->and(Collections::matches($facts, ['activities' => ['canyoning']]))->toBeTrue()
        ->and(Collections::matches($facts, ['any' => [['keywords' => ['λίμν']], ['activities' => ['caving']]]]))->toBeFalse()
        ->and(Collections::matches($facts, ['max_ele' => 1000]))->toBeFalse();
});

it('needs min_hits keyword mentions and a season that allows the collection', function () {
    $facts = ['text' => Collections::normalize('Δάσος οξιάς, δάσος ελάτης. Beech forest.'), 'season' => 'καλοκαιρι summer', 'max_ele' => null, 'distance' => null, 'ascent' => null, 'difficulty' => null, 'activities' => [], 'protected' => false];
    $keywords = ['δάσ', 'οξι', 'έλατ', 'forest', 'beech'];

    expect(Collections::matches($facts, ['keywords' => $keywords, 'min_hits' => 6]))->toBeTrue()
        ->and(Collections::matches($facts, ['keywords' => $keywords, 'min_hits' => 7]))->toBeFalse()
        ->and(Collections::matches($facts, ['season_allows' => ['φθιν', 'autumn']]))->toBeFalse()
        ->and(Collections::matches(['season' => ''] + $facts, ['season_allows' => ['φθιν', 'autumn']]))->toBeTrue();
});

it('renders a seasonal collection page with its routes only', function () {
    $this->get('/collections/winter-low-elevation')->assertOk()
        ->assertSee('Χειμερινές διαδρομές χαμηλού υψομέτρου')
        ->assertSee('Βόλτα στην ακτή')
        ->assertDontSee('Φαράγγι του Βίκου')
        ->assertSee('"ItemList"', false);

    $this->get('/en/collections/winter-low-elevation')->assertOk()->assertSee('Low-elevation winter routes');
    $this->get('/collections/nope')->assertNotFound();
});

it('lets a route_collections row override a seasonal collection and serves hand-picked ones', function () {
    $override = RouteCollection::create(['title' => 'Χειμώνας κοντά στη θάλασσα', 'slug' => 'winter-low-elevation', 'status' => 'published']);
    $override->setTranslation('en', 'title', 'Winter by the sea');
    $curated = RouteCollection::create(['title' => 'Οι αγαπημένες μας', 'slug' => 'favourites', 'status' => 'published', 'description' => 'Επιλογή της ομάδας.']);
    $curated->routes()->attach([$this->gorge->id => ['position' => 0], $this->draft->id => ['position' => 1]]);
    RouteCollection::create(['title' => 'Κρυφή', 'slug' => 'hidden', 'status' => 'draft']);

    $this->get('/collections/winter-low-elevation')->assertOk()->assertSee('Χειμώνας κοντά στη θάλασσα');
    $this->get('/en/collections/winter-low-elevation')->assertOk()->assertSee('Winter by the sea');
    $this->get('/collections/favourites')->assertOk()->assertSee('Φαράγγι του Βίκου')->assertDontSee('Δάσος (πρόχειρο)');
    $this->get('/collections/hidden')->assertNotFound();
    $this->get('/collections')->assertOk()->assertSee('Οι αγαπημένες μας')->assertSee('Χειμώνας κοντά στη θάλασσα');
});

it('highlights the collections of the current season on the homepage', function () {
    Carbon::setTestNow('2026-01-15 10:00:00');
    $this->get('/')->assertOk()
        ->assertSee('ar-home-season', false)
        ->assertSee('Χειμερινές διαδρομές χαμηλού υψομέτρου')
        ->assertDontSee('Φθινοπωρινά δάση');

    Carbon::setTestNow('2026-10-15 10:00:00');
    $this->get('/en/')->assertOk()->assertSee('Autumn forests')->assertSee('Routes for this season');
    Carbon::setTestNow();
});

it('lets editors manage route collections in /admin', function () {
    $this->actingAs(User::factory()->create(['role' => 'editor']));
    Activity::create(['name' => 'Hiking', 'slug' => 'hiking']);

    $this->get(route('admin.route-collections.index'))->assertOk();
    $this->post(route('admin.route-collections.store'), [
        'title' => 'Κορυφές', 'slug' => 'peaks', 'status' => 'published', 'sort' => 1,
        'routes' => [$this->forest->id, $this->gorge->id],
        'tr' => ['en' => ['title' => 'Peaks']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $collection = RouteCollection::where('slug', 'peaks')->firstOrFail();
    expect($collection->routes()->pluck('routes.id')->sort()->values()->all())->toBe([7201, 7202])
        ->and($collection->tr('title', 'en'))->toBe('Peaks');
    $this->get('/en/collections/peaks')->assertOk()->assertSee('Peaks');
});
