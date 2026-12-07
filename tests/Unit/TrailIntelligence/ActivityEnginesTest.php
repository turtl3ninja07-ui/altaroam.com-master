<?php

use App\Services\TrailIntelligence\Activity\ActivityFactory;
use App\Services\TrailIntelligence\DifficultyEngine;
use App\Services\TrailIntelligence\TimeEngine;

function ti_stats(float $d, float $a, float $g = 0, float $alt = 800, float $descent = 0): array
{
    return ['distance_km' => $d, 'ascent_m' => $a, 'descent_m' => $descent, 'max_grade_percent' => $g, 'max_elevation_m' => $alt, 'point_count' => 500, 'is_loop' => false];
}

it('computes hiking time with Naismith plus penalties, rounded to 5 minutes', function () {
    $engine = new TimeEngine;

    expect($engine->calculate(ti_stats(10, 600))['duration_minutes'])->toBe(180)
        ->and($engine->calculate(ti_stats(10, 600))['duration'])->toBe('3 ώρες')
        // grade ≥ 25 % → +0.20 h (192 min → 190)
        ->and($engine->calculate(ti_stats(10, 600, 26))['duration'])->toBe('3 ώρες 10 λεπτά')
        // grade ≥ 35 % → +0.35 h
        ->and($engine->calculate(ti_stats(10, 600, 36))['duration_minutes'])->toBe(200)
        // descent 1200 → +min(0.75, 700/1400) = +0.5 h
        ->and($engine->calculate(ti_stats(10, 600, 0, 800, 1200))['duration_minutes'])->toBe(210)
        // minimum 0.5 h
        ->and($engine->calculate(ti_stats(0.5, 0))['duration'])->toBe('30 λεπτά');
});

it('scores hiking difficulty with the spec thresholds', function () {
    $d = fn (array $s) => (new DifficultyEngine)->calculate($s, (new TimeEngine)->calculate($s))['difficulty'];

    expect($d(ti_stats(20, 1400)))->toBe('Δύσκολο')
        ->and($d(ti_stats(8, 250)))->toBe('Μέτριο')
        ->and($d(ti_stats(5, 100)))->toBe('Εύκολο')
        ->and($d(ti_stats(5, 250)))->toBe('Εύκολο'); // score 3 < 3.5

    // hours ≥ 4.5 adds 1 → 4 → Μέτριο
    expect((new DifficultyEngine)->calculate(ti_stats(5, 250), ['duration_hours' => 4.5])['difficulty'])->toBe('Μέτριο');
    // max elevation ≥ 2200 adds 1
    expect((new DifficultyEngine)->calculate(ti_stats(5, 250, 0, 2300), ['duration_hours' => 0])['difficulty_score'])->toBe(4.0);
});

it('maps Greek difficulty labels to route difficulty keys', function () {
    expect(DifficultyEngine::key('Εύκολο'))->toBe('easy')
        ->and(DifficultyEngine::key('Εύκολη'))->toBe('easy')
        ->and(DifficultyEngine::key('Μέτρια'))->toBe('moderate')
        ->and(DifficultyEngine::key('Μεσαίο'))->toBe('moderate')
        ->and(DifficultyEngine::key('Απαιτητική'))->toBe('hard')
        ->and(DifficultyEngine::key('Πολύ απαιτητική'))->toBe('hard')
        ->and(DifficultyEngine::key('Δύσκολη'))->toBe('hard')
        ->and(DifficultyEngine::key('???'))->toBeNull();
});

it('profiles hiking with fitness level', function () {
    $a = ActivityFactory::make('hiking')->analyze(ti_stats(5, 100));

    expect($a['activity'])->toBe('hiking')
        ->and($a['suitable_for'])->toBe('Πεζοπορία')
        ->and($a['fitness_level'])->toBe('Αρχάριοι')
        ->and($a['route_type'])->toBe('Από σημείο σε σημείο');
});

it('profiles mountaineering', function () {
    $m = ActivityFactory::make('mountaineering');

    expect($m->analyze(ti_stats(14, 1200, 40))['difficulty']['difficulty'])->toBe('Πολύ απαιτητική')
        ->and($m->analyze(ti_stats(8, 700, 30))['difficulty']['difficulty'])->toBe('Απαιτητική')
        ->and($m->analyze(ti_stats(8, 700))['difficulty']['difficulty'])->toBe('Μέτρια')
        ->and($m->analyze(ti_stats(1, 0))['difficulty']['difficulty'])->toBe('Εύκολη')
        ->and($m->analyze(ti_stats(4.2, 500))['time']['duration_minutes'])->toBe(120)
        ->and($m->analyze(ti_stats(1, 0))['time']['duration_minutes'])->toBe(45)
        ->and($m->analyze(ti_stats(1, 0))['needs_activity_verification'])->toContain('Έκθεση');
});

it('profiles MTB speed, physical difficulty and discipline', function () {
    $m = ActivityFactory::make('mtb');

    expect($m->analyze(ti_stats(26, 0))['time']['duration_minutes'])->toBe(120) // 13 km/h
        ->and($m->analyze(ti_stats(18, 0, 30))['time']['duration_minutes'])->toBe(120) // 9 km/h
        ->and($m->analyze(ti_stats(45, 1400))['difficulty']['difficulty'])->toBe('Δύσκολη')
        ->and($m->analyze(ti_stats(12, 350))['difficulty']['difficulty'])->toBe('Μέτρια')
        ->and($m->analyze(ti_stats(5, 100))['difficulty']['difficulty'])->toBe('Εύκολη')
        ->and($m->analyze(ti_stats(35, 500))['discipline'])->toBe('XC / Marathon')
        ->and($m->analyze(ti_stats(10, 500, 36))['discipline'])->toBe('Trail / Enduro (προς επιβεβαίωση)')
        ->and($m->analyze(ti_stats(10, 500, 41))['technical_difficulty'])->toBe('Πιθανώς δύσκολη')
        ->and($m->analyze(ti_stats(10, 500))['surface'])->toBe('Δεν προκύπτει αξιόπιστα από το GPX');
});

it('profiles trail running', function () {
    $t = ActivityFactory::make('trail_running');

    expect($t->analyze(ti_stats(16, 0))['time']['duration_minutes'])->toBe(120)
        ->and($t->analyze(ti_stats(8, 250))['difficulty']['difficulty'])->toBe('Μέτριο')
        ->and($t->analyze(ti_stats(30, 1200))['difficulty']['difficulty'])->toBe('Δύσκολο')
        ->and($t->analyze(ti_stats(2, 0))['difficulty']['difficulty'])->toBe('Εύκολο');
});

it('accepts trail-running and trail_running and outputs the form slug', function () {
    expect(ActivityFactory::sanitize('trail-running'))->toBe('trail_running')
        ->and(ActivityFactory::sanitize('trail_running'))->toBe('trail_running')
        ->and(ActivityFactory::sanitize('kayak'))->toBe('hiking')
        ->and(ActivityFactory::slug('trail_running'))->toBe('trail-running')
        ->and(ActivityFactory::slug('mtb'))->toBe('mtb')
        ->and(ActivityFactory::make('trail-running')->key())->toBe('trail_running');
});
