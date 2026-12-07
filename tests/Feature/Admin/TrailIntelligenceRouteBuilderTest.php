<?php

use App\Models\Landscape;
use App\Services\Ai\AiException;
use App\Services\TrailIntelligence\RouteBuilder;
use App\Services\TrailIntelligence\TrailIntelligenceException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

function tib_gpx(): string
{
    $xml = '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1"><wpt lat="40.7700" lon="21.4000"><name>Αφετηρία Φλώρινας</name><type>trailhead</type></wpt><trk><trkseg>';
    for ($i = 0; $i < 40; $i++) {
        $xml .= '<trkpt lat="'.(40.770 - $i * 0.0005).'" lon="'.(21.400 - $i * 0.0004).'"><ele>'.(700 + $i * 12).'</ele></trkpt>';
    }

    return $xml.'</trkseg></trk></gpx>';
}

function tib_fake_osm(): void
{
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::response([
            'display_name' => 'Φλώρινα, Ελλάς',
            'address' => ['city' => 'Φλώρινα', 'municipality' => 'Δήμος Φλώρινας', 'state_district' => 'Περιφερειακή Ενότητα Φλώρινας', 'state' => 'Μακεδονία', 'country' => 'Ελλάς'],
        ]),
        'overpass.kumi.systems/*' => Http::response([
            'elements' => [
                ['type' => 'node', 'id' => 1, 'lat' => 40.7605, 'lon' => 21.3922, 'tags' => ['natural' => 'peak', 'name' => 'Κορυφή Προφήτη Ηλία', 'ele' => '1100']],
                ['type' => 'node', 'id' => 2, 'lat' => 40.7650, 'lon' => 21.3960, 'tags' => ['amenity' => 'place_of_worship', 'name' => 'Άγιος Γεώργιος']],
                ['type' => 'way', 'id' => 3, 'center' => ['lat' => 40.765, 'lon' => 21.396], 'tags' => ['highway' => 'path', 'surface' => 'dirt']],
                ['type' => 'way', 'id' => 4, 'center' => ['lat' => 40.762, 'lon' => 21.394], 'tags' => ['highway' => 'track', 'surface' => 'gravel']],
                ['type' => 'way', 'id' => 5, 'center' => ['lat' => 40.761, 'lon' => 21.393], 'tags' => ['landuse' => 'forest']],
            ],
        ]),
        'api.openai.com/*' => Http::response([
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode([
                'title' => 'Πεζοπορική διαδρομή',
                'location' => 'πλησίον Φλώρινας',
                'overview' => 'Η διαδρομή ξεκινά από τη Φλώρινα. Ανεβαίνει προς την κορυφή.',
                'route_description' => 'Αναλυτική περιγραφή της διαδρομής.',
                'highlights' => ['Κορυφή Προφήτη Ηλία'],
                'tips' => ['Πάρε νερό'],
                'attention' => [],
                'difficulty' => 'Εύκολο',
                'estimated_duration' => '1 ώρα',
                'route_type' => 'Κυκλική',
                'best_season' => ['Χειμώνας'],
                'suitable_for' => 'Όλους',
                'used_pois' => ['Κορυφή Προφήτη Ηλία'],
                'needs_verification' => [],
            ], JSON_UNESCAPED_UNICODE)]]]],
        ]),
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    config([
        'services.ai.provider' => null,
        'services.ai.osm_enabled' => true,
        'services.openai.key' => 'sk-test',
        'services.openai.model' => 'gpt-5-mini',
        'services.gemini.key' => null,
    ]);
});

it('analyzes a GPX with faked Nominatim and Overpass', function () {
    tib_fake_osm();
    Landscape::create(['title' => 'Ορεινή ζώνη', 'slug' => 'oreini-zoni', 'narrative_label' => 'ορεινή ζώνη πάνω από τη Φλώρινα', 'type' => 'landscape', 'south' => 40.74, 'west' => 21.37, 'north' => 40.78, 'east' => 21.41, 'priority' => 76, 'title_eligible' => false]);

    $r = app(RouteBuilder::class)->analyze(tib_gpx(), 'trail-running', null, 7, 'test.gpx');

    expect($r['token'])->toHaveLength(32)
        ->and($r['fields'])->toHaveKeys(['distance', 'elevation', 'start_point', 'end_point', 'location', 'duration', 'difficulty', 'difficulty_key', 'season', 'route_type', 'suitable_for', 'activity', 'activity_type', 'fitness_level', 'technical_difficulty', 'physical_difficulty', 'mtb_discipline', 'bike_type', 'surface_type', 'rideability', 'hike_a_bike'])
        ->and($r['fields']['activity'])->toBe('trail-running')
        ->and($r['fields']['suitable_for'])->toBe('Trail Running')
        ->and($r['fields']['start_point'])->toBe('40.770000, 21.400000')
        ->and($r['fields']['elevation'])->toStartWith('+')
        ->and($r['fields']['location'])->toBe('Φλώρινα, Περιφερειακή Ενότητα Φλώρινας')
        ->and($r['fields']['difficulty_key'])->toBeIn(['easy', 'moderate', 'hard'])
        ->and($r['pois_count'])->toBe(2)
        ->and($r['osm_endpoint'])->toBe('overpass.kumi.systems')
        ->and($r['warning'])->toBe('')
        ->and($r['provider'])->toBe('openai')
        ->and($r['has_api_key'])->toBeTrue()
        ->and($r['source'])->toBeNull()
        ->and($r['stats'])->toHaveKeys(['point_count', 'distance_km', 'ascent_m', 'descent_m', 'min_elevation_m', 'max_elevation_m', 'max_grade_percent', 'is_loop', 'start_end_distance_m'])
        ->and($r['analysis'])->toHaveKeys(['time', 'difficulty', 'season', 'title', 'poi_intelligence', 'route_resolution', 'route_sequence', 'terrain_intelligence', 'landscape_intelligence', 'confidence'])
        ->and($r['analysis']['landscape_intelligence']['objects'][0]['label'])->toBe('ορεινή ζώνη πάνω από τη Φλώρινα')
        ->and($r['analysis']['title']['title'])->not->toMatch('/Δήμος|Περιφέρεια/u')
        ->and(Cache::has('arairb_7_'.$r['token']))->toBeTrue();

    // Nominatim is cached: the 6 targets collapse to unique coordinates, one HTTP call each.
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'nominatim') && str_contains($req->header('User-Agent')[0], 'AltaRoam-Trail-Intelligence/3.2.0'));
});

it('warns instead of failing when Overpass is down', function () {
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::response(['address' => ['village' => 'Σκοπιά']]),
        'overpass*' => Http::response('busy', 504),
    ]);

    $r = app(RouteBuilder::class)->analyze(tib_gpx(), 'hiking', null, 7);

    expect($r['warning'])->toBe(RouteBuilder::OSM_WARNING)
        ->and($r['pois_count'])->toBe(0)
        ->and($r['fields']['activity'])->toBe('hiking');
});

it('validates the GPX upload', function (string $xml, string $file, string $message) {
    expect(fn () => app(RouteBuilder::class)->analyze($xml, 'hiking', null, 1, $file))
        ->toThrow(TrailIntelligenceException::class, $message);
})->with([
    'not gpx extension' => [fn () => tib_gpx(), 'track.kml', 'Επιτρέπονται μόνο αρχεία .gpx.'],
    'bad xml' => ['<gpx><trk>', 'a.gpx', 'Το αρχείο δεν είναι έγκυρο GPX.'],
    'one point' => ['<gpx><trk><trkseg><trkpt lat="40.7" lon="21.4"/></trkseg></trk></gpx>', 'a.gpx', 'Το GPX δεν έχει αρκετά σημεία.'],
    'empty' => ['', 'a.gpx', 'Δεν επιλέχθηκε GPX αρχείο.'],
]);

it('rejects GPX files larger than 15 MB', function () {
    app(RouteBuilder::class)->analyze('<gpx>'.str_repeat('a', 15 * 1024 * 1024), 'hiking', null, 1);
})->throws(TrailIntelligenceException::class, 'Το GPX είναι μεγαλύτερο από 15 MB.');

it('generates a normalized draft with OpenAI and consumes the token', function () {
    tib_fake_osm();
    $builder = app(RouteBuilder::class);
    $analysis = $builder->analyze(tib_gpx(), 'hiking', null, 7);

    $r = $builder->generate($analysis['token'], 7);

    expect($r['cached'])->toBeFalse()
        ->and($r['provider'])->toBe('openai')
        ->and($r['fields'])->toHaveKeys(['route_title', 'location', 'duration', 'difficulty', 'difficulty_key', 'season', 'overview', 'route_description', 'highlights', 'tips', 'attention', 'route_type', 'suitable_for', 'activity', 'distance', 'elevation', 'start_point', 'end_point'])
        // generic AI title replaced by the deterministic one
        ->and($r['fields']['route_title'])->toBe($analysis['analysis']['title']['title'])
        ->and($r['fields']['difficulty'])->toBe($analysis['fields']['difficulty'])
        ->and($r['fields']['duration'])->toBe($analysis['fields']['duration'])
        ->and($r['fields']['location'])->toBe('Φλώρινα, Περιφερειακή Ενότητα Φλώρινας')
        ->and($r['fields']['attention'])->toBe('Το περιεχόμενο αποτελεί προσχέδιο προς ανθρώπινο έλεγχο και όχι οδηγία πλοήγησης.')
        ->and($r['fields']['overview'])->toStartWith('Η διαδρομή ξεκινά')
        ->and($r['needs_verification'])->toContain('Βατότητα και σήμανση του μονοπατιού')
        ->and($r['used_pois'])->toBe(['Κορυφή Προφήτη Ηλία']);

    Http::assertSent(function (Request $req) {
        if (! str_contains($req->url(), 'api.openai.com/v1/responses')) {
            return false;
        }

        return $req['store'] === false
            && $req['text']['format']['name'] === 'altaroam_route_draft'
            && $req['text']['format']['strict'] === true
            && str_starts_with($req['instructions'], 'Είσαι ο συντάκτης διαδρομών του AltaRoam.')
            && json_decode($req['input'], true)['selected_activity'] === 'hiking';
    });

    // single use
    expect(fn () => $builder->generate($analysis['token'], 7))
        ->toThrow(TrailIntelligenceException::class, 'Η ανάλυση έληξε. Ανέλυσε ξανά το GPX.');

    // a re-analysis of the same GPX hits the draft cache
    $again = $builder->analyze(tib_gpx(), 'hiking', null, 7);
    expect($builder->generate($again['token'], 7)['cached'])->toBeTrue();
    expect(collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'api.openai.com'))->count())->toBe(1);
});

it('returns 410 for an unknown or expired token', function () {
    try {
        app(RouteBuilder::class)->generate(str_repeat('x', 32), 7);
        $this->fail('expected exception');
    } catch (TrailIntelligenceException $e) {
        expect($e->getCode())->toBe(410)->and($e->getMessage())->toBe('Η ανάλυση έληξε. Ανέλυσε ξανά το GPX.');
    }
});

it('throws AiException when no API key is configured', function () {
    tib_fake_osm();
    config(['services.openai.key' => null]);
    $builder = app(RouteBuilder::class);
    $analysis = $builder->analyze(tib_gpx(), 'hiking', null, 7);

    expect($analysis['has_api_key'])->toBeFalse()->and($analysis['provider'])->toBeNull();

    $builder->generate($analysis['token'], 7);
})->throws(AiException::class);
