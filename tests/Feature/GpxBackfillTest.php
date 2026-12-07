<?php

use App\Models\Route;
use App\Models\RouteGpxFile;
use Illuminate\Support\Facades\Storage;

it('fills missing start coordinates and elevation range from the GPX file', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/t.gpx', '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'
        .'<trkpt lat="39.1000000" lon="21.2000000"><ele>900</ele></trkpt><trkpt lat="39.1010000" lon="21.2010000"><ele>950</ele></trkpt></trkseg></trk></gpx>');
    $route = Route::forceCreate(['id' => 5001, 'title' => 'T', 'slug' => 't', 'status' => 'published', 'distance_raw' => '12 km']);
    RouteGpxFile::forceCreate(['route_id' => $route->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/t.gpx']);

    $this->artisan('altaroam:gpx-backfill')->assertSuccessful();

    $route->refresh();
    expect($route->start_lat)->toBe(39.1)
        ->and($route->start_lng)->toBe(21.2)
        ->and($route->gpx_min_ele)->toBe(900)
        ->and($route->gpx_max_ele)->toBe(950)
        ->and($route->distance_raw)->toBe('12 km');
});
