<?php

use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\User;
use App\Services\Weather\OpenMeteo;
use App\Services\Weather\RoutePoints;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

function openMeteoSample(array $overrides = []): array
{
    return array_replace_recursive([
        'latitude' => 37.93, 'longitude' => 24.74, 'elevation' => 950.0, 'timezone' => 'Europe/Athens',
        'current' => [
            'time' => '2026-11-29T22:45', 'temperature_2m' => 7.4, 'apparent_temperature' => 0.7, 'relative_humidity_2m' => 88,
            'is_day' => 0, 'weather_code' => 61, 'precipitation' => 0.0, 'wind_speed_10m' => 38.6, 'wind_gusts_10m' => 107.6, 'wind_direction_10m' => 31,
        ],
        'daily' => [
            'time' => ['2026-11-29', '2026-11-30', '2026-12-01'],
            'weather_code' => [95, 61, 73],
            'temperature_2m_max' => [11.0, 7.0, 3.6],
            'temperature_2m_min' => [7.0, 3.5, 1.7],
            'precipitation_sum' => [5.5, 2.0, 0.3],
            'precipitation_probability_max' => [95, 40, 28],
            'snowfall_sum' => [0.0, 0.0, 1.4],
            'wind_speed_10m_max' => [39.2, 50.8, 55.1],
            'wind_gusts_10m_max' => [107.6, 125.3, 125.3],
            'sunrise' => ['2026-11-29T07:15', '2026-11-30T07:16', '2026-12-01T07:17'],
            'sunset' => ['2026-11-29T17:02', '2026-11-30T17:02', '2026-12-01T17:01'],
            'uv_index_max' => [1.45, 0.55, 0.45],
        ],
    ], $overrides);
}

beforeEach(function () {
    $this->withoutVite();
    Cache::flush();
    Http::preventStrayRequests();

    $this->author = User::create([
        'username' => 'walker', 'slug' => 'walker', 'email' => 'walker@example.com',
        'password' => 'secret-password', 'display_name' => 'Walker', 'role' => 'member',
    ]);
    $this->andros = Route::create([
        'user_id' => $this->author->id, 'title' => 'Andros Route', 'slug' => 'andros-route-100-km', 'status' => 'published',
        'published_at' => now(), 'start_lat' => 37.92939487, 'start_lng' => 24.73735996, 'gpx_max_ele' => 971,
    ]);
    $this->nowhere = Route::create([
        'user_id' => $this->author->id, 'title' => 'Χωρίς συντεταγμένες', 'slug' => 'no-coords', 'status' => 'published', 'published_at' => now(),
    ]);
});

it('returns a compact payload, corrected for the route max elevation at the highest point', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoSample())]);

    $this->getJson('/conditions/route/andros-route-100-km?at=summit')
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=900, public')
        ->assertJsonPath('current.temp', 7)
        ->assertJsonPath('current.group', 'rain')
        ->assertJsonPath('current.gusts', 108)
        ->assertJsonPath('daily.0.group', 'storm')
        ->assertJsonPath('daily.2.snow', 1.4)
        ->assertJsonPath('sunrise', '07:15')
        ->assertJsonPath('sunset', '17:02')
        ->assertJsonPath('wind_caution', 'severe')
        ->assertJsonPath('snow_expected', true)
        ->assertJsonCount(3, 'daily');

    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), OpenMeteo::ENDPOINT)
        && $r['latitude'] == 37.93 && $r['longitude'] == 24.74 && $r['elevation'] == 950
        && $r['forecast_days'] == 3 && str_contains($r['daily'], 'snowfall_sum') && str_contains($r['current'], 'wind_gusts_10m'));
});

it('caches the forecast per rounded coordinate', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoSample())]);

    $this->getJson('/conditions/route/andros-route-100-km?at=summit')->assertOk();
    $this->getJson('/conditions/route/andros-route-100-km?at=summit')->assertOk();
    // A route ~300 m away with the same elevation band shares the entry
    expect(app(OpenMeteo::class)->forecast(37.9311, 24.7402, 960))->not->toBeNull();

    Http::assertSentCount(1);
});

it('returns 204 when Open-Meteo fails, remembers the failure, and the page still renders', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response('oops', 500)]);

    $this->get('/conditions/route/andros-route-100-km')->assertNoContent();
    $this->get('/conditions/route/andros-route-100-km')->assertNoContent();
    Http::assertSentCount(1);

    $this->get('/routes/andros-route-100-km')->assertOk()->assertSee('data-conditions-url', false);
});

it('returns 204 on timeouts and unusable responses', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));
    $this->get('/conditions/route/andros-route-100-km')->assertNoContent();

    Cache::flush();
    Http::fake(['api.open-meteo.com/*' => Http::response(['error' => true, 'reason' => 'bad'])]);
    $this->get('/conditions/route/andros-route-100-km')->assertNoContent();
});

it('renders the conditions card only for routes with coordinates', function () {
    $this->get('/routes/andros-route-100-km')
        ->assertOk()
        ->assertSee('ar-cond--route', false)
        ->assertSee('/conditions/route/andros-route-100-km', false)
        ->assertSee('Δεδομένα: Open-Meteo.com')
        ->assertSee('Καιρός τώρα');

    $this->get('/en/routes/andros-route-100-km')->assertOk()->assertSee('Data: Open-Meteo.com')->assertSee('Weather now');

    $this->get('/routes/no-coords')->assertOk()->assertDontSee('data-conditions-url', false);
    $this->get('/conditions/route/no-coords')->assertNoContent();
    Http::assertNothingSent();
});

it('shows the weather of an unpublished route to its author and to moderators only', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoSample())]);
    $this->andros->forceFill(['status' => 'draft'])->save();
    $url = '/conditions/route/andros-route-100-km';

    $this->getJson($url)->assertNotFound();
    $this->actingAs(User::factory()->create(['role' => 'member']))->getJson($url)->assertNotFound();

    foreach ([$this->author, User::factory()->create(['role' => 'editor'])] as $user) {
        $response = $this->actingAs($user)->getJson($url)->assertOk()->assertJsonPath('current.temp', 7);
        expect($response->headers->get('Cache-Control'))->toContain('no-store')->not->toContain('public');
        $this->get('/routes/andros-route-100-km')->assertOk()->assertSee('ar-cond--route', false);
    }
});

it('404s for unpublished routes', function () {
    Route::create(['title' => 'Draft', 'slug' => 'draft-route', 'status' => 'pending', 'start_lat' => 38.1, 'start_lng' => 22.1]);

    $this->get('/conditions/route/draft-route')->assertNotFound();
    $this->get('/conditions/route/missing')->assertNotFound();
});

it('serves refuge conditions only when coordinates exist', function () {
    $refuge = Refuge::create(['title' => 'Καταφύγιο', 'slug' => 'katafygio-test', 'status' => 'published', 'elevation_raw' => '1.540 μ.']);

    $this->get('/conditions/refuge/katafygio-test')->assertNoContent();
    $this->get('/katafygia/katafygio-test')->assertOk()->assertDontSee('ar-cond--refuge', false);

    if (! Schema::hasColumn('refuges', 'latitude')) {
        Http::assertNothingSent();

        return;
    }

    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoSample())]);
    $refuge->forceFill(['latitude' => 37.95, 'longitude' => 22.4])->save();

    $this->get('/katafygia/katafygio-test')->assertOk()->assertSee('ar-cond--refuge', false)->assertSee('Καιρός στο καταφύγιο');
    $this->getJson('/conditions/refuge/katafygio-test')->assertOk()->assertJsonPath('current.temp', 7);
    Http::assertSent(fn (Request $r) => $r['elevation'] == 1550 && $r['latitude'] == 37.95);
});

it('maps WMO codes to groups and translated labels', function () {
    expect(OpenMeteo::codeGroup(0))->toBe('clear')
        ->and(OpenMeteo::codeGroup(2))->toBe('partly')
        ->and(OpenMeteo::codeGroup(48))->toBe('fog')
        ->and(OpenMeteo::codeGroup(82))->toBe('rain')
        ->and(OpenMeteo::codeGroup(86))->toBe('snow')
        ->and(OpenMeteo::codeGroup(99))->toBe('storm')
        ->and(OpenMeteo::codeGroup(null))->toBe('unknown')
        ->and(__('conditions.codes.95'))->toBe('Καταιγίδα')
        ->and(__('conditions.codes.95', [], 'en'))->toBe('Thunderstorm');
});

function hourlySample(array $stormHours = [], int $cape = 120, float $freezing = 1890.0): array
{
    $time = $codes = $freezingLevels = $capes = [];
    foreach (['2026-11-29', '2026-11-30', '2026-12-01'] as $d => $date) {
        for ($h = 0; $h < 24; $h++) {
            $time[] = sprintf('%sT%02d:00', $date, $h);
            $codes[] = in_array("{$d}:{$h}", $stormHours, true) ? 95 : 3;
            $freezingLevels[] = $freezing + $d * 300 + ($h === 6 ? -40 : 0);
            $capes[] = $d === 1 && $h === 15 ? $cape : 50;
        }
    }

    return ['time' => $time, 'weather_code' => $codes, 'freezing_level_height' => $freezingLevels, 'cape' => $capes];
}

it('adds freezing level and thunderstorm risk per day from the hourly series', function () {
    $sample = openMeteoSample(['daily' => ['weather_code' => [3, 61, 73]]]);
    $sample['hourly'] = hourlySample(stormHours: ['2:16'], cape: 1000);
    $data = app(OpenMeteo::class)->normalize($sample);

    // Lowest hour of the day (1850 m) rounded to 50 m; the point (950 m) is below it
    expect($data['daily'][0]['freezing'])->toBe(1850)
        ->and($data['daily'][0]['below_zero'])->toBeFalse()
        ->and($data['daily'][1]['freezing'])->toBe(2150)
        ->and($data['freezing_level'])->toBe(1850)
        ->and($data['freezing_min'])->toBe(1850)
        ->and($data['daily'][0]['storm'])->toBeNull()
        // CAPE 1000 J/kg and a 40% chance of rain → possible; a forecast thunderstorm hour → likely
        ->and($data['daily'][1]['storm'])->toBe('possible')
        ->and($data['daily'][2]['storm'])->toBe('likely')
        ->and($data['storm_risk'])->toBe('likely');

    $high = app(OpenMeteo::class)->normalize(array_replace($sample, ['elevation' => 2400.0]));
    expect($high['daily'][0]['below_zero'])->toBeTrue();

    // No hourly block (partial responses): the fields are simply empty
    $plain = app(OpenMeteo::class)->normalize(openMeteoSample(['daily' => ['weather_code' => [3, 3, 3]]]));
    expect($plain['daily'][0]['freezing'])->toBeNull()
        ->and($plain['storm_risk'])->toBeNull()
        ->and(OpenMeteo::stormRisk(96, false, null, null))->toBe('likely');
});

it('requests the hourly freezing level and CAPE series', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoSample())]);

    $this->getJson('/conditions/route/andros-route-100-km')->assertOk()->assertJsonPath('storm_risk', 'likely');

    Http::assertSent(fn (Request $r) => str_contains((string) $r['hourly'], 'freezing_level_height') && str_contains((string) $r['hourly'], 'cape'));
});

it('forecasts the route start and the highest GPX point separately', function () {
    Storage::fake('uploads');
    $pts = '';
    foreach ([[37.9294, 24.7374, 120], [37.9500, 24.7600, 700], [37.9700, 24.7900, 1310], [37.9600, 24.8000, 900]] as [$lat, $lng, $ele]) {
        $pts .= "<trkpt lat=\"{$lat}\" lon=\"{$lng}\"><ele>{$ele}</ele></trkpt>";
    }
    Storage::disk('uploads')->put('altaroam-gpx/peak.gpx', '<?xml version="1.0"?><gpx version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$pts.'</trkseg></trk></gpx>');
    RouteGpxFile::forceCreate(['route_id' => $this->andros->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/peak.gpx']);

    $points = RoutePoints::resolve($this->andros->fresh());
    expect($points['start'])->toMatchArray(['lat' => 37.92939487, 'ele' => 120])
        ->and($points['summit'])->toBe(['lat' => 37.97, 'lng' => 24.79, 'ele' => 1310]);

    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoSample())]);
    $this->getJson('/conditions/route/andros-route-100-km')->assertOk();
    $this->getJson('/conditions/route/andros-route-100-km?at=summit')->assertOk();

    Http::assertSent(fn (Request $r) => $r['latitude'] == 37.93 && $r['elevation'] == 100);
    Http::assertSent(fn (Request $r) => $r['latitude'] == 37.97 && $r['longitude'] == 24.79 && $r['elevation'] == 1300);

    $this->get('/routes/andros-route-100-km')->assertOk()
        ->assertSee('data-point="start"', false)
        ->assertSee('data-point="summit"', false)
        ->assertSee('Ψηλότερο σημείο')
        ->assertSee('Μηδενική ισόθερμη');
    $this->get('/en/routes/andros-route-100-km')->assertOk()->assertSee('Highest point')->assertSee('Freezing level');
});

it('drops the summit point when it is practically the start', function () {
    $flat = Route::create([
        'title' => 'Coast', 'slug' => 'coast', 'status' => 'published', 'published_at' => now(),
        'start_lat' => 37.5, 'start_lng' => 24.5, 'gpx_max_ele' => 40,
    ]);

    expect(RoutePoints::resolve($flat)['summit'])->toBeNull()
        ->and(RoutePoints::resolve($this->andros)['summit'])->toBe(['lat' => 37.92939487, 'lng' => 24.73735996, 'ele' => 971]);

    $this->get('/routes/coast')->assertOk()->assertSee('ar-cond--route', false)->assertDontSee('data-point="summit"', false);
});
