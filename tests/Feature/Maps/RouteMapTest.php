<?php

use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\WaterPoint;
use App\Support\Maps\TrackGeometry;
use Illuminate\Support\Facades\Storage;

function gpxTrack(int $points): string
{
    $pts = '';
    for ($i = 0; $i < $points; $i++) {
        $pts .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', 39 + $i * 0.001, 21 + ($i % 2) * 0.000001 + $i * 0.001, 800 + $i);
    }

    return '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$pts.'</trkseg></trk></gpx>';
}

it('simplifies a straight GPX line to its end points', function () {
    $segments = TrackGeometry::fromGpx(gpxTrack(200));

    expect($segments)->toHaveCount(1)
        ->and($segments[0])->toHaveCount(2)
        ->and($segments[0][0])->toBe([21.0, 39.0]);
});

it('rejects GPX with entity declarations', function () {
    expect(TrackGeometry::fromGpx('<!DOCTYPE x [<!ENTITY a "b">]><gpx/>'))->toBe([]);
});

it('serves the route track, start/finish and water points as GeoJSON', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/m.gpx', gpxTrack(50));
    $route = Route::forceCreate(['id' => 6001, 'title' => 'Map', 'slug' => 'map-route', 'status' => 'published']);
    RouteGpxFile::forceCreate(['route_id' => $route->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/m.gpx']);
    WaterPoint::forceCreate(['route_id' => $route->id, 'title' => 'Βρύση', 'latitude' => 39.01, 'longitude' => 21.01, 'status' => 'published']);

    $kinds = collect($this->getJson('/routes/map-route/map.json')->assertOk()->json('features'))->pluck('properties.kind');

    expect($kinds->all())->toBe(['track', 'start', 'end', 'water']);
});

it('hides the map data of unpublished routes', function () {
    Route::forceCreate(['id' => 6002, 'title' => 'Draft', 'slug' => 'draft-route', 'status' => 'draft']);

    $this->getJson('/routes/draft-route/map.json')->assertNotFound();
});

it('shows the MapLibre map on a route page with a GPX and keeps Wikiloc otherwise', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/m.gpx', gpxTrack(10));
    $withGpx = Route::forceCreate(['id' => 6003, 'title' => 'With GPX', 'slug' => 'with-gpx', 'status' => 'published', 'wikiloc_id' => 123456]);
    RouteGpxFile::forceCreate(['route_id' => $withGpx->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/m.gpx']);
    Route::forceCreate(['id' => 6004, 'title' => 'Wikiloc only', 'slug' => 'wikiloc-only', 'status' => 'published', 'wikiloc_embed_raw' => 'https://www.wikiloc.com/x-123456', 'wikiloc_id' => 123456]);

    $this->get('/routes/with-gpx')->assertOk()->assertSee('arMap(', false)->assertSee('map.json', false);
    $this->get('/routes/wikiloc-only')->assertOk()->assertDontSee('arMap(', false)->assertSee('wikiloc.com/wikiloc/embedv2.do', false);
});

it('builds an elevation profile sampled by distance', function () {
    $profile = TrackGeometry::profile(gpxTrack(500), samples: 50);

    expect(count($profile))->toBeLessThanOrEqual(51)->toBeGreaterThan(40)
        ->and($profile[0])->toBe([0.0, 800, 21.0, 39.0])
        ->and(end($profile)[1])->toBe(1299)
        ->and(end($profile)[0])->toBeGreaterThan(60.0);
});

it('includes the elevation profile in the map data', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/p.gpx', gpxTrack(30));
    $route = Route::forceCreate(['id' => 6005, 'title' => 'Profile', 'slug' => 'profile-route', 'status' => 'published']);
    RouteGpxFile::forceCreate(['route_id' => $route->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/p.gpx']);

    $profile = $this->getJson('/routes/profile-route/map.json')->assertOk()->json('profile');

    expect($profile)->not->toBeEmpty()->and($profile[0][1])->toBe(800);
});
