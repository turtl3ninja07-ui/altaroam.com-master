<?php

use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteGpxFile;
use Illuminate\Support\Facades\Storage;

/** A straight GPX track from ($lat, $lng) heading north-east, $points points ~140 m apart, climbing 5 m each. */
function discoveryGpx(float $lat, float $lng, int $points = 20, string $name = 't'): string
{
    $pts = '';
    for ($i = 0; $i < $points; $i++) {
        $pts .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', $lat + $i * 0.001, $lng + $i * 0.001, 500 + $i * 5);
    }

    return '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><name>'.$name.'</name><trkseg>'.$pts.'</trkseg></trk></gpx>';
}

/** A published route starting at ($lat, $lng), optionally with a GPX file on the fake uploads disk. */
function discoveryRoute(int $id, string $slug, float $lat, float $lng, array $attributes = [], bool $gpx = false): Route
{
    $route = Route::forceCreate(array_merge([
        'id' => $id, 'title' => 'Διαδρομή '.$slug, 'slug' => $slug, 'status' => 'published',
        'published_at' => now()->subDays($id % 50), 'start_lat' => $lat, 'start_lng' => $lng,
        'distance_km' => 6, 'ascent_m' => 300, 'difficulty' => 'easy',
    ], $attributes));
    if ($gpx) {
        Storage::disk('uploads')->put("altaroam-gpx/{$slug}.gpx", discoveryGpx($lat, $lng, 20, $slug));
        RouteGpxFile::forceCreate(['route_id' => $route->id, 'disk' => 'uploads', 'path' => "altaroam-gpx/{$slug}.gpx"]);
    }

    return $route;
}

function discoveryRefuge(string $slug, ?float $lat, ?float $lng, array $attributes = []): Refuge
{
    return Refuge::forceCreate(array_merge([
        'title' => 'Καταφύγιο '.$slug, 'slug' => $slug, 'status' => 'published', 'latitude' => $lat, 'longitude' => $lng, 'elevation_m' => 1500,
    ], $attributes));
}
