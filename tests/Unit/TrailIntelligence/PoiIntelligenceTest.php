<?php

use App\Services\TrailIntelligence\LandmarkRankingEngine;
use App\Services\TrailIntelligence\PoiIntelligence;

function ti_poi_stats(): array
{
    $samples = [];
    for ($i = 0; $i < 10; $i++) {
        $samples[] = ['lat' => 40.70 + $i * 0.02 / 9, 'lon' => 21.40];
    }

    return ['start' => ['lat' => 40.70, 'lon' => 21.40], 'end' => ['lat' => 40.72, 'lon' => 21.40], 'sample_points' => $samples];
}

it('scores and classifies POIs', function () {
    $pois = [
        ['name' => 'Κορυφή Άλφα', 'category' => 'peak', 'lat' => 40.70 + 4 * 0.02 / 9, 'lon' => 21.40],
        ['name' => 'Άγιος Νικόλαος', 'category' => 'place_of_worship', 'lat' => 40.711, 'lon' => 21.40, 'tags' => ['amenity' => 'place_of_worship']],
        ['name' => 'Μακρινό', 'category' => 'village', 'lat' => 40.71, 'lon' => 21.43],
        ['name' => 'Δήμος Φλώρινας', 'category' => 'village', 'lat' => 40.712, 'lon' => 21.40],
        ['name' => 'Μεσοχώρι', 'category' => 'village', 'lat' => 40.71, 'lon' => 21.402],
        ['name' => 'Κρύα Βρύση', 'category' => 'spring', 'lat' => 40.705, 'lon' => 21.406],
    ];

    $r = (new PoiIntelligence)->analyze($pois, ti_poi_stats());
    $byName = fn (array $list) => array_column($list, null, 'name');
    $ranked = $byName($r['ranked']);
    $ignored = $byName($r['ignored']);

    expect($ranked['Κορυφή Άλφα']['score'])->toBe(104) // 96 + 8 (≤ 120 m)
        ->and($ranked['Κορυφή Άλφα']['title_eligible'])->toBeTrue()
        ->and($ranked['Μεσοχώρι']['score'])->toBe(91) // 93 − round(209/35) + 4 (≤ 300 m)
        ->and($ranked['Μεσοχώρι']['passage_eligible'])->toBeTrue()
        ->and($ranked['Κρύα Βρύση']['title_eligible'])->toBeFalse()
        ->and(array_column($r['top_pois'], 'name'))->toBe(['Κορυφή Άλφα', 'Μεσοχώρι'])
        ->and(array_column($r['passage_places'], 'name'))->toBe(['Μεσοχώρι'])
        ->and($ignored['Άγιος Νικόλαος']['ignored_reason'])->toBe('Χαμηλή σημασία για τίτλο και κύρια αφήγηση')
        ->and($ignored['Μακρινό']['ignored_reason'])->toBe('Πολύ μακριά από τη χάραξη')
        ->and($ignored['Δήμος Φλώρινας']['score'])->toBe(0)
        ->and($ignored['Δήμος Φλώρινας']['ignored_reason'])->toBe('Χαμηλό relevance score')
        ->and($r['total_detected'])->toBe(6);
});

it('applies the type weights and distance formula', function () {
    expect(PoiIntelligence::weight('city'))->toBe(100)
        ->and(PoiIntelligence::weight('bench'))->toBe(2)
        ->and(PoiIntelligence::weight('something_else'))->toBe(40)
        ->and(PoiIntelligence::score(96, 100, 'Peak'))->toBe(101)
        ->and(PoiIntelligence::score(96, 250, 'Peak'))->toBe(93)
        ->and(PoiIntelligence::score(96, 2000, 'Peak'))->toBe(58) // distance penalty capped at 38
        ->and(PoiIntelligence::normalizeType(['category' => 'chapel']))->toBe('church')
        ->and(PoiIntelligence::titleEligible('ruins', 48, 90))->toBeFalse()
        ->and(PoiIntelligence::titleEligible('viewpoint', 70, 55))->toBeTrue();
});

it('ranks landmarks and ignores generic recording labels', function () {
    $r = new LandmarkRankingEngine;

    expect($r->enrich(['name' => 'Πριόνια', 'type' => 'waypoint'])['type'])->toBe('trailhead')
        ->and($r->enrich(['name' => 'Μύτικας', 'type' => ''])['landmark_priority'])->toBe(100)
        ->and($r->enrich(['name' => 'Σκάλα', 'type' => ''])['landmark_priority'])->toBe(96)
        ->and($r->enrich(['name' => 'Καταφύγιο Σπήλιος Αγαπητός', 'type' => ''])['type'])->toBe('alpine_hut')
        ->and($r->enrich(['name' => 'Καταφύγιο Σπήλιος Αγαπητός', 'type' => ''])['landmark_priority'])->toBe(96)
        ->and($r->enrich(['name' => 'first hut', 'type' => 'hut'])['narrative_eligible'])->toBeFalse()
        ->and($r->enrich(['name' => 'turn 2', 'type' => ''])['landmark_ignore_reason'])->not->toBe('')
        ->and($r->enrich(['name' => 'Λιβάδι', 'type' => 'locality'])['title_eligible'])->toBeFalse()
        ->and($r->enrich(['name' => 'Λιβάδι', 'type' => 'locality'])['narrative_eligible'])->toBeTrue();
});
