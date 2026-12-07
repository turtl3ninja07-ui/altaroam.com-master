<?php

use App\Services\TrailIntelligence\ConfidenceEngine;
use App\Services\TrailIntelligence\SeasonEngine;

it('picks season bands from the maximum elevation', function () {
    $s = fn (?int $max) => (new SeasonEngine)->calculate(['max_elevation_m' => $max, 'min_elevation_m' => $max ? 100 : null], ['country' => 'Ελλάς']);

    expect($s(2300)['seasons'])->toBe(['Καλοκαίρι', 'Αρχές Φθινοπώρου'])
        ->and($s(2200)['seasons'])->toBe(['Καλοκαίρι', 'Αρχές Φθινοπώρου'])
        ->and($s(1500)['seasons'])->toBe(['Τέλη Άνοιξης', 'Καλοκαίρι', 'Αρχές Φθινοπώρου'])
        ->and($s(900)['season'])->toBe('Άνοιξη, Καλοκαίρι, Φθινόπωρο')
        ->and($s(600)['seasons'])->toBe(['Άνοιξη', 'Φθινόπωρο', 'Χειμώνας'])
        ->and($s(600)['confidence'])->toBe(72)
        ->and($s(600)['note'])->toBe('Το καλοκαίρι μπορεί να είναι θερμό, ανάλογα με την έκθεση της διαδρομής.')
        ->and($s(null)['confidence'])->toBe(50);
});

it('uses a generic season note outside Greece', function () {
    $r = (new SeasonEngine)->calculate(['max_elevation_m' => 1000], ['country' => 'North Macedonia']);

    expect($r['note'])->toBe('Η εποχή είναι αρχική εκτίμηση βάσει υψομέτρου και χρειάζεται τοπική επιβεβαίωση.');
});

it('weights the overall confidence', function () {
    $stats = ['point_count' => 500, 'max_elevation_m' => 1000, 'max_grade_percent' => 12];
    $analysis = ['difficulty' => ['confidence' => 80], 'time' => ['confidence' => 90], 'season' => ['confidence' => 72], 'title' => ['confidence' => 94]];
    $c = (new ConfidenceEngine)->calculate($stats, ['confidence' => 95], [1, 2, 3], $analysis);

    // 100·.25 + 95·.2 + 68·.1 + 80·.15 + 90·.15 + 72·.05 + 94·.1 = 89.3
    expect($c['overall'])->toBe(89)
        ->and($c['gpx'])->toBe(100)
        ->and($c['pois'])->toBe(68);

    $poor = (new ConfidenceEngine)->calculate(['point_count' => 10, 'max_elevation_m' => null], [], [], []);
    expect($poor['gpx'])->toBe(55)->and($poor['pois'])->toBe(35)->and($poor['overall'])->toBe(17);
});
