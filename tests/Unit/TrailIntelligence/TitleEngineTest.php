<?php

use App\Services\TrailIntelligence\TitleEngine;

function ti_title(string $activity, array $route, bool $loop = false): array
{
    return (new TitleEngine)->build(['is_loop' => $loop], [], [], $activity, '', $route);
}

it('builds loop titles per activity', function () {
    expect(ti_title('hiking', ['start' => 'Φλώρινα', 'returns_to_start' => true])['title'])->toBe('Κυκλική πεζοπορική διαδρομή Φλώρινα')
        ->and(ti_title('mtb', ['start' => 'Φλώρινα'], loop: true)['title'])->toBe('Κυκλική MTB διαδρομή Φλώρινα')
        ->and(ti_title('trail_running', ['start' => 'Φλώρινα'], loop: true)['title'])->toBe('Κυκλική Trail Running διαδρομή Φλώρινα')
        ->and(ti_title('mountaineering', ['start' => 'Φλώρινα'], loop: true)['title'])->toBe('Κυκλική ορειβατική διαδρομή Φλώρινα')
        ->and(ti_title('hiking', ['start' => 'Φλώρινα', 'passages' => ['Σκοπιά']], loop: true)['title'])->toBe('Φλώρινα – Σκοπιά – Φλώρινα')
        ->and(ti_title('hiking', ['start' => 'Φλώρινα', 'passages' => ['Σκοπιά']], loop: true)['candidates'])->toContain('Κυκλική πεζοπορική διαδρομή Φλώρινα – Σκοπιά');
});

it('builds point-to-point titles per activity', function () {
    $route = ['start' => 'Πριόνια', 'finish' => 'Μύτικας'];
    $via = $route + ['title_landmarks' => [['name' => 'Σπήλιος Αγαπητός']]];

    expect(ti_title('hiking', $route)['title'])->toBe('Πριόνια – Μύτικας')
        ->and(ti_title('hiking', $via)['title'])->toBe('Πριόνια – Σπήλιος Αγαπητός – Μύτικας')
        ->and(ti_title('mtb', $route)['title'])->toBe('MTB: Πριόνια – Μύτικας')
        ->and(ti_title('trail_running', $via)['title'])->toBe('Trail Running: Πριόνια – Σπήλιος Αγαπητός – Μύτικας')
        ->and(ti_title('mountaineering', $route)['title'])->toBe('Ανάβαση στο Μύτικας από Πριόνια')
        ->and(ti_title('mountaineering', $via)['title'])->toBe('Πριόνια – Σπήλιος Αγαπητός – Μύτικας')
        ->and(ti_title('hiking', $route)['confidence'])->toBe(94);
});

it('falls back to start-only and generic titles', function () {
    expect(ti_title('hiking', ['start' => 'Φλώρινα', 'finish' => 'Φλώρινα'])['title'])->toBe('Πεζοπορική διαδρομή από Φλώρινα')
        ->and(ti_title('mtb', ['start' => 'Φλώρινα'])['title'])->toBe('MTB διαδρομή από Φλώρινα')
        ->and(ti_title('hiking', [])['title'])->toBe('Πεζοπορική διαδρομή')
        ->and(ti_title('trail_running', [])['title'])->toBe('Trail Running διαδρομή')
        ->and(ti_title('hiking', [])['confidence'])->toBe(52);
});

it('never puts administrative words in titles', function (string $activity, array $route, bool $loop) {
    $r = ti_title($activity, $route, $loop);

    foreach ([$r['title'], ...$r['candidates']] as $title) {
        expect($title)->not->toMatch('/Δήμος|Δημοτική\s+Ενότητα|Περιφερειακή\s+Ενότητα|Περιφέρεια/u');
    }
})->with([
    'prefixed endpoints' => ['hiking', ['start' => 'Δημοτική Ενότητα Μελίτης', 'finish' => 'Δήμος Αμυνταίου'], false],
    'administrative passage' => ['hiking', ['start' => 'Φλώρινα', 'passages' => ['Περιφερειακή Ενότητα Φλώρινας']], true],
    'administrative landmark' => ['mtb', ['start' => 'Α', 'finish' => 'Β', 'title_landmarks' => [['name' => 'Περιφέρεια Δυτικής Μακεδονίας Κέντρο']]], false],
    'mountaineering' => ['mountaineering', ['start' => 'Περιφέρεια Ηπείρου', 'finish' => 'Δήμος Ζαγορίου'], false],
]);
