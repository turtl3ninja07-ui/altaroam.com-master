<?php

use App\Models\Route;
use Illuminate\Support\Facades\Storage;

it('attaches a track JSON as GPX so the route page shows the own map instead of Wikiloc', function () {
    Storage::fake('uploads');
    $route = Route::forceCreate(['id' => 5002, 'title' => 'Γκορτσιά', 'slug' => 'gkortsia', 'status' => 'published', 'wikiloc_id' => 21205099]);
    $json = tempnam(sys_get_temp_dir(), 'trk').'.json';
    file_put_contents($json, json_encode(['name' => 'Γκορτσιά & Πετρόστρουγκα', 'coords' => [[[22.4413, 40.1034, 1176.2, -1], [22.4400, 40.1040, 1190], [22.4390, 40.1050, 1210.4]]]]));

    $this->artisan('altaroam:attach-gpx', ['route' => 'gkortsia', 'file' => $json])->assertSuccessful();

    $route->refresh()->load('gpx');
    expect($route->gpx)->not->toBeNull()
        ->and($route->gpx->contents())->toContain('<name>Γκορτσιά &amp; Πετρόστρουγκα</name>')
        ->and($route->start_lat)->toBe(40.1034)
        ->and($route->gpx_max_ele)->toBe(1210);

    $this->get('/routes/gkortsia')->assertOk()->assertDontSee('embedv2.do', false)->assertSee('ar-map', false);
    $this->artisan('altaroam:attach-gpx', ['route' => '5002', 'file' => $json])->assertFailed();
});

it('rejects a file without track points', function () {
    Route::forceCreate(['id' => 5003, 'title' => 'T', 'slug' => 't3', 'status' => 'published']);
    $json = tempnam(sys_get_temp_dir(), 'trk').'.json';
    file_put_contents($json, '{"coords":[]}');

    $this->artisan('altaroam:attach-gpx', ['route' => 't3', 'file' => $json])->assertFailed();
});
