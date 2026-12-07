<?php

use App\Services\Ai\AiException;
use App\Services\TrailIntelligence\Validator;

function ti_context(string $activity = 'hiking'): array
{
    return [
        'geo' => ['location' => 'Φλώρινα, Περιφερειακή Ενότητα Φλώρινας', 'locality' => 'Φλώρινα'],
        'analysis' => [
            'activity' => $activity,
            'difficulty' => ['difficulty' => 'Μέτριο', 'technicality_verified' => false],
            'time' => ['duration' => '3 ώρες 10 λεπτά'],
            'route_type' => 'Κυκλική',
            'suitable_for' => 'Πεζοπορία',
            'season' => ['seasons' => ['Άνοιξη', 'Φθινόπωρο'], 'note' => 'Σημείωση εποχής.'],
            'title' => ['title' => 'Κυκλική πεζοπορική διαδρομή Φλώρινα – Σκοπιά', 'ranked_pois' => [['name' => 'Σκοπιά'], ['name' => 'Προφήτης Ηλίας']]],
            'needs_activity_verification' => ['Έκθεση'],
        ],
    ];
}

it('forces deterministic fields over the AI draft', function () {
    $draft = Validator::normalizeDraft([
        'title' => 'Ωραία βόλτα στη Σκοπιά',
        'location' => 'πλησίον Φλώρινας',
        'difficulty' => 'Εύκολο',
        'estimated_duration' => '1 ώρα',
        'route_type' => 'Από σημείο σε σημείο',
        'suitable_for' => 'Όλους',
        'best_season' => ['Καλοκαίρι'],
        'highlights' => ['Θέα', 'Δάσος', 'θέα'],
        'overview' => ' Σύντομη. ',
        'route_description' => 'Αναλυτική.',
    ], ti_context());

    expect($draft['difficulty'])->toBe('Μέτριο')
        ->and($draft['estimated_duration'])->toBe('3 ώρες 10 λεπτά')
        ->and($draft['route_type'])->toBe('Κυκλική')
        ->and($draft['suitable_for'])->toBe('Πεζοπορία')
        ->and($draft['best_season'])->toBe(['Άνοιξη', 'Φθινόπωρο'])
        ->and($draft['location'])->toBe('Φλώρινα, Περιφερειακή Ενότητα Φλώρινας')
        ->and($draft['title'])->toBe('Ωραία βόλτα στη Σκοπιά')
        ->and($draft['highlights'])->toBe(['Θέα', 'Δάσος'])
        ->and($draft['overview'])->toBe('Σύντομη.');
});

it('adds the default attention and verification items', function () {
    $draft = Validator::normalizeDraft(['title' => 'Τίτλος'], ti_context());

    expect($draft['attention'])->toBe(['Το περιεχόμενο αποτελεί προσχέδιο προς ανθρώπινο έλεγχο και όχι οδηγία πλοήγησης.'])
        ->and($draft['needs_verification'])->toBe([
            'Βατότητα και σήμανση του μονοπατιού',
            'Τρέχουσες συνθήκες και τυχόν περιορισμοί πρόσβασης',
            'Σημείωση εποχής.',
            'Η τεχνικότητα του εδάφους δεν προκύπτει μόνο από το GPX.',
            'Έκθεση',
        ])
        // highlights padded from ranked POIs and the locality
        ->and($draft['highlights'])->toBe(['Σκοπιά', 'Προφήτης Ηλίας', 'Φλώρινα']);
});

it('replaces empty, generic, administrative or wrong-activity titles', function (string $title, string $activity) {
    expect(Validator::normalizeDraft(['title' => $title], ti_context($activity))['title'])
        ->toBe('Κυκλική πεζοπορική διαδρομή Φλώρινα – Σκοπιά');
})->with([
    'empty' => ['', 'hiking'],
    'generic' => ['Πεζοπορική διαδρομή 12,5 km', 'hiking'],
    'generic loop' => ['Κυκλική πεζοπορική διαδρομή', 'hiking'],
    'administrative' => ['Διαδρομή στον Δήμο και την Περιφέρεια Δυτικής Μακεδονίας', 'hiking'],
    'hiking title for MTB' => ['Πεζοπορική βόλτα στη Σκοπιά', 'mtb'],
    'MTB title for mountaineering' => ['MTB: Φλώρινα – Σκοπιά', 'mountaineering'],
    'hiking title for trail running' => ['Πεζοπορία στη Σκοπιά', 'trail_running'],
]);

it('rejects incomplete AI drafts and normalizes enums', function () {
    $ok = Validator::sanitizeAiDraft(['overview' => 'Α', 'route_description' => 'Β', 'difficulty' => 'Χαλαρό', 'route_type' => 'Κυκλική', 'tips' => 'Ένα tip']);

    expect($ok['difficulty'])->toBe('Μη προσδιορισμένο')
        ->and($ok['route_type'])->toBe('Κυκλική')
        ->and($ok['tips'])->toBe(['Ένα tip']);

    Validator::sanitizeAiDraft(['overview' => 'Α', 'route_description' => '']);
})->throws(AiException::class);
