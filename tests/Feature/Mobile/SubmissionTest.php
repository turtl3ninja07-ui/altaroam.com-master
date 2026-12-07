<?php

require_once __DIR__.'/MobileTestHelpers.php';

use App\Models\Route;
use App\Models\TrailReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const VALID_GPX = '<?xml version="1.0" encoding="UTF-8"?><gpx version="1.1" creator="AltaRoam" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'
    .'<trkpt lat="39.1" lon="22.5"><ele>800</ele></trkpt><trkpt lat="39.2" lon="22.6"><ele>1210.4</ele></trkpt></trkseg></trk></gpx>';

beforeEach(function () {
    Storage::fake('uploads');
    config(['mobile.site_url' => 'https://altaroam.com']);
    $this->user = mobileUser(['role' => 'contributor']);
    $this->token = mobileToken($this->user);
});

function routeForm(array $overrides = []): array
{
    return $overrides + [
        'title' => 'Νέα διαδρομή στο Πήλιο',
        'location' => 'Πήλιο',
        'difficulty' => 'Μέτρια',
        'overview' => 'Σύντομη περιγραφή',
        'route_description' => "Αναλυτική\nπεριγραφή",
        'distance' => '12 km',
        'duration' => '4:30',
        'elevation' => '+650',
        'embed_map' => 'https://loc.wiki/t/123456?wa=sc',
    ];
}

it('creates a pending route with cover and GPX stored on the uploads disk', function () {
    $response = $this->post(MOBILE_BASE.'/routes/create', routeForm([
        'cover_image' => UploadedFile::fake()->image('cover.jpg', 800, 600),
        'gpx_file' => UploadedFile::fake()->createWithContent('my track.gpx', VALID_GPX),
    ]), mobileHeaders($this->token));

    $response->assertStatus(201)->assertExactJson([
        'id' => $response->json('id'), 'status' => 'pending', 'message' => 'Η διαδρομή αποθηκεύτηκε και βρίσκεται σε αναμονή για έλεγχο.',
    ]);
    $route = Route::with('gpx', 'thumbnail')->find($response->json('id'));
    expect($route->status)->toBe('pending')
        ->and($route->user_id)->toBe($this->user->id)
        ->and($route->excerpt)->toBe('Σύντομη περιγραφή')
        ->and($route->description)->toBe("Αναλυτική\nπεριγραφή")
        ->and($route->difficulty)->toBe('moderate')
        ->and($route->difficulty_raw)->toBe('Μέτρια')
        ->and($route->distance_km)->toBe(12.0)
        ->and($route->duration_minutes)->toBe(270)
        ->and($route->gpx->path)->toStartWith('altaroam-gpx/')
        ->and($route->gpx->max_ele)->toBe(1210)
        ->and($route->thumbnail)->not->toBeNull();
    Storage::disk('uploads')->assertExists($route->gpx->path);
    Storage::disk('uploads')->assertExists($route->thumbnail->path);

    // it shows up in /routes/mine with the status fields and no permalink
    $mine = $this->getJson(MOBILE_BASE.'/routes/mine', mobileHeaders($this->token))->assertOk();
    expect($mine->json('counts'))->toBe(['total' => 1, 'publish' => 0, 'pending' => 1, 'draft' => 0, 'future' => 0, 'private' => 0])
        ->and($mine->json('items.0.post_status'))->toBe('pending')
        ->and($mine->json('items.0.status_label'))->toBe('Σε αναμονή ελέγχου')
        ->and($mine->json('items.0.permalink'))->toBe('')
        ->and($mine->json('items.0.gpx_url'))->toBe('https://altaroam.com/storage/uploads/'.$route->gpx->path)
        ->and(array_slice(array_keys($mine->json('items.0')), -3))->toBe(['post_status', 'status_label', 'submitted_at']);
    // not public until published
    mobileError($this->getJson(MOBILE_BASE.'/routes/'.$route->id, mobileHeaders()), 404, 'altaroam_route_not_found');
});

it('validates route submissions', function () {
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['title' => '']), mobileHeaders($this->token)), 400, 'altaroam_route_missing');
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['difficulty' => 'Εύκολο']), mobileHeaders($this->token)), 400, 'altaroam_route_difficulty');
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['title' => str_repeat('α', 161)]), mobileHeaders($this->token)), 400, 'altaroam_route_too_long');
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['embed_map' => 'javascript:alert(1)']), mobileHeaders($this->token)), 400, 'altaroam_route_map');
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['season' => str_repeat('x', 101)]), mobileHeaders($this->token)), 400, 'altaroam_route_field_too_long');
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['gpx_file' => UploadedFile::fake()->createWithContent('t.gpx', '<gpx>nope</gpx>')]), mobileHeaders($this->token)), 400, 'altaroam_gpx_storage_failed');
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(['cover_image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]), mobileHeaders($this->token)), 400, 'altaroam_cover_type');
    expect(Route::count())->toBe(0);

    $member = mobileUser(['role' => 'member']);
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(), mobileHeaders(mobileToken($member))), 403, 'altaroam_route_forbidden');
});

it('limits route submissions to 5 per hour', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->post(MOBILE_BASE.'/routes/create', routeForm(), mobileHeaders($this->token))->assertStatus(201);
    }
    mobileError($this->post(MOBILE_BASE.'/routes/create', routeForm(), mobileHeaders($this->token)), 429, 'altaroam_route_rate_limited');
});

it('stores trail reports and water confirmations as pending', function () {
    $route = mobileRoute();
    $response = $this->post(MOBILE_BASE.'/routes/'.$route->id.'/reports', [
        'categories' => json_encode(['mud', 'trees', 'bogus']), 'trail_rating' => 'moderate', 'water_status' => 'maybe', 'comment' => 'Λάσπες', 'latitude' => '39.12',
        'photo' => UploadedFile::fake()->image('p.jpg'),
    ], mobileHeaders($this->token));
    $response->assertStatus(201)->assertJsonPath('status', 'pending');
    $report = TrailReport::find($response->json('id'));
    expect($report->categories)->toBe(['mud', 'trees'])->and($report->water_status)->toBe('')->and($report->moderation_status)->toBe('pending')
        ->and($report->photo_media_id)->not->toBeNull();
    // pending reports are not public
    $this->getJson(MOBILE_BASE.'/routes/'.$route->id.'/reports', mobileHeaders())->assertExactJson(['latest' => null, 'items' => [], 'count' => 0]);
    mobileError($this->post(MOBILE_BASE.'/routes/'.$route->id.'/reports', ['categories' => '[]'], mobileHeaders($this->token)), 400, 'altaroam_report_empty');

    $point = WaterPoint::create(['route_id' => $route->id, 'title' => 'Πηγή']);
    $this->postJson(MOBILE_BASE.'/water-points/'.$point->id.'/reports', ['status' => 'yes', 'comment' => 'Τρέχει'], mobileHeaders($this->token))
        ->assertStatus(201)->assertJsonPath('message', 'Η επιβεβαίωση αποθηκεύτηκε και θα εμφανιστεί μετά τον έλεγχο.');
    expect(WaterReport::first()->moderation_status)->toBe('pending');
    mobileError($this->postJson(MOBILE_BASE.'/water-points/'.$point->id.'/reports', ['status' => 'maybe'], mobileHeaders($this->token)), 400, 'altaroam_water_status');
    mobileError($this->postJson(MOBILE_BASE.'/water-points/999999/reports', ['status' => 'yes'], mobileHeaders($this->token)), 404, 'altaroam_water_point_not_found');
});
