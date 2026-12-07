<?php

use App\Models\Route;
use App\Models\RouteGpxFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/AppApiHelpers.php';

if (! function_exists('communityRoute')) {
    /** A published route (merge attributes to change it). */
    function communityRoute(array $attributes = []): Route
    {
        static $n = 0;
        $n++;

        return Route::create($attributes + [
            'title' => "Διαδρομή {$n}", 'slug' => "diadromi-{$n}-".uniqid(), 'status' => 'published', 'published_at' => now(),
            'distance_km' => 12.5, 'ascent_m' => 800, 'difficulty' => 'moderate',
        ]);
    }

    /** A straight 51-point track (≈ 7 km) starting at 39,21 attached to the route as its GPX (fake uploads disk). */
    function communityAttachTrack(Route $route): void
    {
        $pts = '';
        for ($i = 0; $i <= 50; $i++) {
            $pts .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', 39 + $i * 0.001, 21 + $i * 0.001, 800 + $i * 5);
        }
        $xml = '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><trkseg>'.$pts.'</trkseg></trk></gpx>';
        Storage::disk('uploads')->put("altaroam-gpx/{$route->id}.gpx", $xml);
        RouteGpxFile::forceCreate(['route_id' => $route->id, 'disk' => 'uploads', 'path' => "altaroam-gpx/{$route->id}.gpx"]);
        $route->unsetRelation('gpx');
    }

    function communityGpxXml(): string
    {
        $pts = '';
        for ($i = 0; $i <= 20; $i++) {
            $pts .= sprintf('<trkpt lat="%.6F" lon="%.6F"><ele>%d</ele></trkpt>', 39.5 + $i * 0.002, 20.7 + $i * 0.002, 600 + $i * 10);
        }

        return '<?xml version="1.0"?><gpx creator="t" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"><trk><name>T</name><trkseg>'.$pts.'</trkseg></trk></gpx>';
    }
}
