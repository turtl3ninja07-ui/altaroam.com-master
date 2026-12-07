<?php

use App\Models\Landscape;
use App\Services\Ai\SafeUrl;
use App\Services\TrailIntelligence\LandscapeIntelligence;
use App\Services\TrailIntelligence\SourceContent;
use App\Services\TrailIntelligence\TrailIntelligenceException;
use Illuminate\Support\Facades\Http;

function til_samples(): array
{
    $points = [];
    for ($i = 0; $i < 10; $i++) {
        $points[] = ['lat' => 40.770 - $i * 0.002, 'lon' => 21.400];
    }

    return ['sample_points' => $points];
}

it('scores Geo DB landscapes that the track crosses', function () {
    Landscape::create(['title' => 'Φλώρινα', 'slug' => 'florina', 'label' => 'Φλώρινα', 'type' => 'city', 'south' => 40.765, 'west' => 21.39, 'north' => 40.7835, 'east' => 21.425, 'priority' => 100, 'title_eligible' => true]);
    Landscape::create(['title' => 'Περιοχή Σκοπιάς', 'slug' => 'skopia', 'narrative_label' => 'περιοχή της Σκοπιάς', 'type' => 'village', 'south' => 40.757, 'west' => 21.39, 'north' => 40.7645, 'east' => 21.41, 'priority' => 88, 'title_eligible' => true]);
    Landscape::create(['title' => 'Μακριά', 'slug' => 'far', 'type' => 'forest', 'south' => 41.0, 'west' => 22.0, 'north' => 41.1, 'east' => 22.1, 'priority' => 90]);
    Landscape::create(['title' => 'Χωρίς όρια', 'slug' => 'nobox', 'type' => 'forest', 'priority' => 90]);

    $r = (new LandscapeIntelligence)->analyze(til_samples());
    $objects = array_column($r['objects'], null, 'name');

    expect($r['objects'])->toHaveCount(2)
        ->and($objects['Φλώρινα']['coverage'])->toBe(30)
        ->and($objects['Φλώρινα']['score'])->toBe(76) // 100·.65 + 30·.35 = 75.5
        ->and($objects['Φλώρινα']['at_start'])->toBeTrue()
        ->and($objects['Φλώρινα']['label'])->toBe('Φλώρινα')
        ->and($objects['Περιοχή Σκοπιάς']['label'])->toBe('περιοχή της Σκοπιάς')
        ->and($objects['Περιοχή Σκοπιάς']['at_finish'])->toBeFalse()
        ->and(array_column($r['passages'], 'name'))->toBe(['Περιοχή Σκοπιάς'])
        ->and(array_column($r['start_objects'], 'name'))->toBe(['Φλώρινα'])
        ->and($r['writer_facts'][0])->toStartWith('Η χάραξη τέμνει το Geo Object «Φλώρινα»')
        ->and($r['source'])->toBe('AltaRoam Geo Database');
});

it('returns an empty analysis without sample points', function () {
    expect((new LandscapeIntelligence)->analyze([])['objects'])->toBe([]);
});

it('fetches a source reference page through the SSRF guard', function () {
    SafeUrl::resolveUsing(fn () => ['93.184.216.34']);
    Http::preventStrayRequests();
    Http::fake(['trails.example.org/*' => Http::response('<html><head><title>Φαράγγι</title></head><body><nav>Μενού</nav><article><h1>Φαράγγι Βίκου</h1><p>Η διαδρομή περνά από την πέτρινη γέφυρα.</p><li>ok</li></article><footer>©</footer></body></html>', 200, ['Content-Type' => 'text/html'])]);

    $r = (new SourceContent)->fetch('https://trails.example.org/vikos');

    expect($r['title'])->toBe('Φαράγγι')
        ->and($r['host'])->toBe('trails.example.org')
        ->and($r['text'])->toBe("Φαράγγι Βίκου\nΗ διαδρομή περνά από την πέτρινη γέφυρα.")
        ->and($r['word_count'])->toBe(9);

    expect(fn () => (new SourceContent)->fetch('http://localhost/x'))
        ->toThrow(TrailIntelligenceException::class, 'Δεν μπόρεσα να διαβάσω το Source URL: Το URL δεν επιτρέπεται.');
    SafeUrl::resolveUsing(null);
});
