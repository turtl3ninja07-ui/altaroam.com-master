<?php

use App\Services\Osm\NameMatcher;

it('normalises accents, case and punctuation', function () {
    expect(NameMatcher::normalize('Καταφύγιο «Ε. Τσάκος»'))->toBe('καταφυγιο ε τσακοσ')
        ->and(NameMatcher::normalize('  Ζήρεια — 2.374 μ. '))->toBe('ζηρεια 2 374 μ');
});

it('folds Greek and Latin spellings onto the same skeleton', function (string $greek, string $latin) {
    expect(NameMatcher::skeleton($greek))->toBe(NameMatcher::skeleton($latin));
})->with([
    ['Παπαθανασίου', 'Papathanasiou'],
    ['Χατζίδη', 'Chatzidi'],
    ['Χατζίδη', 'Hatzidi'],
    ['Μπάφι', 'Bafi'],
    ['Φλαμπούρι', 'Flambouri'],
    ['Δέφνερ', 'Defner'],
    ['Ζήρεια', 'Ziria'],
    ['Ευταξίας', 'Eftaxias'],
    ['Λεοντόπουλος', 'Leontopoulos'],
    ['Γκιώνα', 'Giona'],
    ['Φτερόλακκα', 'Fterolakka'],
]);

it('drops generic words, initials and genitive -s', function () {
    expect(NameMatcher::tokens('Καταφύγιο Δ. Χατζίδης'))->toBe(['hatzidi'])
        ->and(NameMatcher::tokens('Chatzidi Refuge'))->toBe(['hatzidi'])
        ->and(NameMatcher::tokens('Καταφύγιο ΕΟΣ Αγρινίου'))->toBe(['agriniu'])
        ->and(NameMatcher::tokens('Καταφύγιο Λακκώματα — Καλιακούδα 1450 μ.'))->toBe(['lakomata', 'kaliakuda'])
        ->and(NameMatcher::tokens('Mountain hut of Mt. Ziria'))->toBe(['ziria']);
});

it('scores matching names high across scripts and unrelated names low', function () {
    expect(NameMatcher::similarity('Καταφύγιο Α. Παπαθανασίου', 'Katafygio Papathanasiou'))->toBe(1.0)
        ->and(NameMatcher::similarity('Καταφύγιο Μπάφι', 'Bafi Refuge'))->toBe(1.0)
        ->and(NameMatcher::similarity('Καταφύγιο Ε. Τσάκος', 'Καταφύγιο "Βαγγέλης Τσάκος"'))->toBeGreaterThan(0.8)
        ->and(NameMatcher::similarity('Καταφύγιο Φλαμπούρι', 'Flamburi'))->toBeGreaterThan(0.85)
        ->and(NameMatcher::similarity('Καταφύγιο Μπάφι', 'Καταφύγιο ΕΟΣ Αγρινίου'))->toBe(0.0)
        ->and(NameMatcher::similarity('Καταφύγιο', 'Refuge'))->toBe(0.0);
});

it('tolerates small spelling differences', function () {
    expect(NameMatcher::tokenSimilarity('papathanasiu', 'papathanasi'))->toBeGreaterThan(0.85)
        ->and(NameMatcher::tokenSimilarity('kisavu', 'kisavo'))->toBeGreaterThan(0.8)
        ->and(NameMatcher::tokenSimilarity('bavi', 'agriniu'))->toBeLessThan(0.3);
});
