<?php

use App\Services\TrailIntelligence\GpxParser;
use App\Services\TrailIntelligence\TrailIntelligenceException;

/**
 * @param  array<int, array{0: float, 1: float, 2?: float|null}>  $points
 * @param  array<int, array{name: string, lat: float, lon: float, type?: string}>  $waypoints
 */
function ti_gpx(array $points, array $waypoints = [], bool $namespaced = true): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?>'
        .($namespaced ? '<gpx version="1.1" creator="test" xmlns="http://www.topografix.com/GPX/1/1">' : '<gpx version="1.1">');
    foreach ($waypoints as $w) {
        $xml .= '<wpt lat="'.$w['lat'].'" lon="'.$w['lon'].'"><name>'.$w['name'].'</name>'.(isset($w['type']) ? '<type>'.$w['type'].'</type>' : '').'</wpt>';
    }
    $xml .= '<trk><trkseg>';
    foreach ($points as $p) {
        $xml .= '<trkpt lat="'.$p[0].'" lon="'.$p[1].'">'.(isset($p[2]) ? '<ele>'.$p[2].'</ele>' : '').'</trkpt>';
    }

    return $xml.'</trkseg></trk></gpx>';
}

/** 20 points heading north, 0.001° (~111 m) apart, elevation +10 m per point. */
function ti_line(int $n = 20, float $step = 10): array
{
    $points = [];
    for ($i = 0; $i < $n; $i++) {
        $points[] = [40.700 + $i * 0.001, 21.400, 100 + $i * $step];
    }

    return $points;
}

it('computes distance, smoothed ascent, grade and endpoints', function () {
    $stats = (new GpxParser)->parse(ti_gpx(ti_line()));

    expect($stats['point_count'])->toBe(20)
        ->and($stats['distance_km'])->toBe(2.11)
        // raw climb is 190 m; the 7-point moving average dampens both ends → 160 m
        ->and($stats['ascent_m'])->toBe(160)
        ->and($stats['descent_m'])->toBe(0)
        ->and($stats['min_elevation_m'])->toBe(100)
        ->and($stats['max_elevation_m'])->toBe(290)
        ->and($stats['max_grade_percent'])->toBe(9.0)
        ->and($stats['is_loop'])->toBeFalse()
        ->and($stats['start'])->toBe(['lat' => 40.7, 'lon' => 21.4])
        ->and($stats['high_point']['ele'])->toBe(290.0)
        ->and($stats['sample_points'])->toHaveCount(10)
        ->and($stats['route_points'])->toHaveCount(20)
        ->and(end($stats['route_points'])['progress_percent'])->toEqual(100.0);
});

it('ignores elevation noise of 2 m or less', function () {
    $points = [];
    for ($i = 0; $i < 30; $i++) {
        $points[] = [40.7 + $i * 0.001, 21.4, 500 + ($i % 2 ? 2 : -2)];
    }
    $stats = (new GpxParser)->parse(ti_gpx($points));

    expect($stats['ascent_m'])->toBe(0)->and($stats['descent_m'])->toBe(0);
});

it('detects loops when start and end are within 250 m', function () {
    $loop = [[40.700, 21.400, 100], [40.705, 21.400, 120], [40.705, 21.406, 130], [40.700, 21.406, 120], [40.7015, 21.4, 100]];
    $open = [[40.700, 21.400, 100], [40.705, 21.400, 120], [40.705, 21.406, 130], [40.703, 21.406, 120]];

    $stats = (new GpxParser)->parse(ti_gpx($loop));
    expect($stats['is_loop'])->toBeTrue()->and($stats['start_end_distance_m'])->toBeLessThanOrEqual(250);
    expect((new GpxParser)->parse(ti_gpx($open))['is_loop'])->toBeFalse();
});

it('parses named waypoints with type or sym, namespaced or not', function () {
    $gpx = ti_gpx(ti_line(5), [
        ['name' => 'Πριόνια', 'lat' => 40.7, 'lon' => 21.4, 'type' => 'trailhead'],
        ['name' => 'Χωρίς τύπο', 'lat' => 40.701, 'lon' => 21.4],
        ['name' => '', 'lat' => 40.702, 'lon' => 21.4],
    ], namespaced: false);

    $wpts = (new GpxParser)->parse($gpx)['gpx_waypoints'];

    expect($wpts)->toHaveCount(2)
        ->and($wpts[0])->toBe(['name' => 'Πριόνια', 'type' => 'trailhead', 'lat' => 40.7, 'lon' => 21.4])
        ->and($wpts[1]['type'])->toBe('waypoint');
});

it('falls back to route points when there is no track', function () {
    $xml = '<gpx xmlns="http://www.topografix.com/GPX/1/1"><rte><rtept lat="40.7" lon="21.4"/><rtept lat="40.71" lon="21.4"/></rte></gpx>';
    $stats = (new GpxParser)->parse($xml);

    expect($stats['point_count'])->toBe(2)->and($stats['max_elevation_m'])->toBeNull();
});

it('rejects GPX files with fewer than 2 points', function () {
    (new GpxParser)->parse(ti_gpx([[40.7, 21.4, 100]]));
})->throws(TrailIntelligenceException::class, 'Το GPX δεν έχει αρκετά σημεία.');

it('rejects invalid XML', function () {
    (new GpxParser)->parse('<gpx><trk>');
})->throws(TrailIntelligenceException::class, 'Το αρχείο δεν είναι έγκυρο GPX.');
