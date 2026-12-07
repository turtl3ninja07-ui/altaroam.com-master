<?php

use App\Services\Osm\Geo;
use App\Services\Osm\Track;

it('computes great-circle distances', function () {
    // one degree of latitude ≈ 111.2 km
    expect(Geo::distance(38.0, 23.0, 39.0, 23.0))->toEqualWithDelta(111195, 50)
        ->and(Geo::distance(38.0, 23.0, 38.0, 23.0))->toBe(0.0);
});

it('measures point-to-segment distance and position', function () {
    // segment along the equator-ish parallel at 38°N, point 0.001° north of its middle (≈ 111 m)
    [$d, $t] = Geo::pointToSegment(38.001, 23.005, 38.0, 23.0, 38.0, 23.01);
    expect($d)->toEqualWithDelta(111.2, 0.5)->and($t)->toEqualWithDelta(0.5, 0.001);

    // beyond the end: distance to the end point, t clamped to 1
    [$d, $t] = Geo::pointToSegment(38.0, 23.02, 38.0, 23.0, 38.0, 23.01);
    expect($t)->toBe(1.0)->and($d)->toEqualWithDelta(Geo::distance(38.0, 23.02, 38.0, 23.01), 1);
});

it('locates a point along a multi-segment track (buffer math)', function () {
    $track = new Track([[[38.0, 23.0], [38.0, 23.01], [38.01, 23.01]]], tolerance: 0);
    $leg = Geo::distance(38.0, 23.0, 38.0, 23.01);

    $hit = $track->locate(38.0005, 23.005); // ≈ 55 m north of the first leg's middle
    expect($hit['distance'])->toEqualWithDelta(55.6, 0.5)
        ->and($hit['along'])->toEqualWithDelta($leg / 2, 2);

    $hit = $track->locate(38.005, 23.0105); // ≈ 44 m east of the second leg's middle
    expect($hit['distance'])->toEqualWithDelta(43.8, 1)
        ->and($hit['along'])->toEqualWithDelta($leg + Geo::distance(38.0, 23.01, 38.01, 23.01) / 2, 2)
        ->and($track->length())->toEqualWithDelta($leg + 1112, 2);

    // 150 m buffer
    expect($track->locate(38.0005, 23.005)['distance'] <= 150)->toBeTrue()
        ->and($track->locate(38.003, 23.005)['distance'] <= 150)->toBeFalse();
});

it('simplifies lines but keeps their ends and shape', function () {
    $line = [];
    for ($i = 0; $i <= 100; $i++) {
        $line[] = [38.0, 23.0 + $i * 0.0001]; // straight
    }
    $line[50] = [38.001, 23.005]; // one 111 m spike
    $simple = Geo::simplify($line, 20);
    // the straight runs collapse to their ends; the spike and its two neighbours stay
    expect($simple)->toHaveCount(5)
        ->and($simple[0])->toBe([38.0, 23.0])
        ->and($simple)->toContain([38.001, 23.005])
        ->and(end($simple))->toBe($line[100]);
});

it('tests points against rings with holes and split outlines', function () {
    $outerA = [[38.0, 23.6], [38.0, 23.8], [38.3, 23.8]];
    $outerB = [[38.3, 23.8], [38.3, 23.6], [38.0, 23.6]];
    $hole = [[38.1, 23.65], [38.1, 23.75], [38.2, 23.75], [38.2, 23.65], [38.1, 23.65]];

    expect(Geo::pointInRings(38.05, 23.7, [$outerA, $outerB, $hole]))->toBeTrue()
        ->and(Geo::pointInRings(38.15, 23.7, [$outerA, $outerB, $hole]))->toBeFalse()   // in the hole
        ->and(Geo::pointInRings(38.5, 23.7, [$outerA, $outerB, $hole]))->toBeFalse()    // outside
        ->and(Geo::pointInRings(38.15, 23.7, [$outerA, $outerB]))->toBeTrue();
});

it('reads tracks from GPX and pads bounding boxes', function () {
    $track = Track::fromGpx((string) file_get_contents(__DIR__.'/../../Fixtures/osm/track.gpx'));
    expect($track)->not->toBeNull()
        ->and($track->start())->toBe([38.17, 23.7])
        ->and($track->end())->toBe([38.18, 23.72])
        ->and($track->length())->toEqualWithDelta(2071, 15);

    [$s, $w, $n, $e] = $track->bbox(150);
    expect($s)->toBeLessThan(38.17)->and($n)->toBeGreaterThan(38.18)
        ->and(38.17 - $s)->toEqualWithDelta(150 / 111195, 0.00001);

    expect(Track::fromGpx('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><gpx/>'))->toBeNull();
});
