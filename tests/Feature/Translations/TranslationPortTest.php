<?php

use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteStage;
use App\Services\Translations\TranslationPorter;

beforeEach(function () {
    $this->file = tempnam(sys_get_temp_dir(), 'tr').'.json';

    $this->region = RefugeRegion::create(['name' => 'Μακεδονία', 'slug' => 'makedonia']);
    $this->refuge = Refuge::create([
        'title' => 'Καταφύγιο Τζέκη', 'slug' => 'katafygio-tzeki', 'status' => 'published',
        'refuge_region_id' => $this->region->id, 'mountain' => 'Χορτιάτης', 'notes' => '',
    ]);
    $this->route = Route::forceCreate(['id' => 501, 'title' => 'Μονοπάτι Βίκου', 'slug' => 'vikos', 'status' => 'published', 'season' => 'Άνοιξη']);
    $this->draft = Route::forceCreate(['id' => 502, 'title' => 'Πρόχειρο', 'slug' => 'draft', 'status' => 'draft']);
    $this->stage = RouteStage::create(['route_id' => 501, 'day' => 1, 'position' => 1, 'title' => 'Πρώτη μέρα']);
    $this->draftStage = RouteStage::create(['route_id' => 502, 'day' => 1, 'position' => 1, 'title' => 'Κρυφή μέρα']);
    $this->guide = Guide::create(['title' => 'Οδηγός', 'slug' => 'odigos', 'status' => 'published']);
    $this->section = GuideSection::create(['guide_id' => $this->guide->id, 'position' => 1, 'title' => 'Ενότητα', 'content' => '<p>Κείμενο <strong>έντονο</strong></p>']);
});

afterEach(fn () => @unlink($this->file));

function readExport(string $file): array
{
    return json_decode(file_get_contents($file), true);
}

function fillTranslations(array $rows, array $map): array
{
    foreach ($rows as &$row) {
        foreach ($row['fields'] as $field => &$data) {
            $data['translation'] = $map["{$row['type']}#{$row['id']}.{$field}"] ?? $data['translation'];
        }
    }

    return $rows;
}

it('exports only published content with non-empty Greek source', function () {
    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file])->assertSuccessful();
    $rows = collect(readExport($this->file));

    $route = $rows->firstWhere(fn ($r) => $r['type'] === 'route' && $r['id'] === 501);
    expect($route['fields'])->toHaveKeys(['title', 'season'])
        ->and($route['fields']['title'])->toMatchArray(['source' => 'Μονοπάτι Βίκου', 'translation' => null])
        ->and($route['fields']['title']['source_hash'])->toBeString();
    expect($rows->contains(fn ($r) => $r['type'] === 'route' && $r['id'] === 502))->toBeFalse();
    expect($rows->contains(fn ($r) => $r['type'] === 'route_stage' && $r['id'] === $this->stage->id))->toBeTrue();
    expect($rows->contains(fn ($r) => $r['type'] === 'route_stage' && $r['id'] === $this->draftStage->id))->toBeFalse();
    expect($rows->contains(fn ($r) => $r['type'] === 'guide_section' && $r['id'] === $this->section->id))->toBeTrue();
    expect($rows->contains(fn ($r) => $r['type'] === 'refuge_region'))->toBeTrue();

    $refuge = $rows->firstWhere(fn ($r) => $r['type'] === 'refuge');
    expect($refuge['fields'])->toHaveKeys(['title', 'mountain'])->not->toHaveKey('notes');
});

it('round-trips translations through export and import', function () {
    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file])->assertSuccessful();
    $rows = fillTranslations(readExport($this->file), [
        'route#501.title' => 'Vikos Trail',
        "refuge#{$this->refuge->id}.title" => 'Tzeki Refuge',
        "guide_section#{$this->section->id}.content" => '<p>Text <strong>bold</strong></p>',
    ]);
    file_put_contents($this->file, json_encode($rows));

    $this->artisan('altaroam:translations-import', ['file' => $this->file])
        ->expectsOutputToContain('Applied 3 fields on 3 items')
        ->assertSuccessful();

    expect($this->route->fresh()->tr('title', 'en'))->toBe('Vikos Trail')
        ->and($this->refuge->fresh()->tr('title', 'en'))->toBe('Tzeki Refuge')
        ->and($this->section->fresh()->tr('content', 'en'))->toBe('<p>Text <strong>bold</strong></p>')
        ->and($this->route->fresh()->tr('season', 'en'))->toBe('Άνοιξη');

    // --missing-only now leaves the translated fields out
    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file, '--missing-only' => true])->assertSuccessful();
    $route = collect(readExport($this->file))->firstWhere(fn ($r) => $r['type'] === 'route' && $r['id'] === 501);
    expect($route['fields'])->not->toHaveKey('title')->toHaveKey('season');
});

it('does not write anything on a dry run', function () {
    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file])->assertSuccessful();
    file_put_contents($this->file, json_encode(fillTranslations(readExport($this->file), ['route#501.title' => 'Vikos Trail'])));

    $this->artisan('altaroam:translations-import', ['file' => $this->file, '--dry-run' => true])
        ->expectsOutputToContain('Dry run: would apply 1 fields on 1 items')
        ->assertSuccessful();

    expect($this->route->fresh()->translationFor('en', 'title'))->toBeNull();
});

it('skips fields whose Greek source changed since the export unless forced', function () {
    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file])->assertSuccessful();
    file_put_contents($this->file, json_encode(fillTranslations(readExport($this->file), [
        'route#501.title' => 'Vikos Trail',
        'route#501.season' => 'Spring',
    ])));
    $this->route->update(['title' => 'Φαράγγι Βίκου']);

    $this->artisan('altaroam:translations-import', ['file' => $this->file])
        ->expectsOutputToContain('Greek source changed since export')
        ->expectsOutputToContain('route#501.title')
        ->assertSuccessful();

    $route = $this->route->fresh();
    expect($route->translationFor('en', 'title'))->toBeNull()
        ->and($route->translationFor('en', 'season'))->toBe('Spring');

    $this->artisan('altaroam:translations-import', ['file' => $this->file, '--force' => true])->assertSuccessful();
    expect($this->route->fresh()->translationFor('en', 'title'))->toBe('Vikos Trail');
});

it('never overwrites existing translations unless asked', function () {
    $this->route->setTranslation('en', 'title', 'Hand-written title');
    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file])->assertSuccessful();
    file_put_contents($this->file, json_encode(fillTranslations(readExport($this->file), ['route#501.title' => 'Vikos Trail'])));

    $this->artisan('altaroam:translations-import', ['file' => $this->file])
        ->expectsOutputToContain('kept existing (use --overwrite): 1')
        ->assertSuccessful();
    expect($this->route->fresh()->translationFor('en', 'title'))->toBe('Hand-written title');

    $this->artisan('altaroam:translations-import', ['file' => $this->file, '--overwrite' => true])->assertSuccessful();
    expect($this->route->fresh()->translationFor('en', 'title'))->toBe('Vikos Trail');
});

it('reports unknown ids, unknown types and non-translatable fields without failing', function () {
    file_put_contents($this->file, json_encode([
        ['type' => 'route', 'id' => 99999, 'fields' => ['title' => ['source' => 'Χ', 'translation' => 'X']]],
        ['type' => 'spaceship', 'id' => 1, 'fields' => []],
        ['type' => 'route', 'id' => 501, 'fields' => [
            'slug' => ['source' => 'vikos', 'translation' => 'hacked'],
            'title' => ['source' => 'Μονοπάτι Βίκου', 'translation' => 'Vikos Trail'],
        ]],
    ]));

    $this->artisan('altaroam:translations-import', ['file' => $this->file])
        ->expectsOutputToContain('Skipped, id not found: 1')
        ->expectsOutputToContain('route#99999')
        ->expectsOutputToContain('Skipped, invalid: 2')
        ->expectsOutputToContain('Applied 1 fields on 1 items')
        ->assertSuccessful();

    expect($this->route->fresh()->translationFor('en', 'title'))->toBe('Vikos Trail')
        ->and($this->route->fresh()->slug)->toBe('vikos');
});

it('rejects a file that is not a JSON list', function () {
    file_put_contents($this->file, '{"nope": true}');
    $this->artisan('altaroam:translations-import', ['file' => $this->file])->assertFailed();
});

it('matches guide sections by guide and position when their ids differ between databases', function () {
    $guide = Guide::forceCreate(['id' => 9101, 'title' => 'Οδηγός', 'slug' => 'odigos-x', 'status' => 'published']);
    GuideSection::forceCreate(['id' => 501, 'guide_id' => $guide->id, 'position' => 2, 'title' => 'Ενότητα']);
    $porter = app(TranslationPorter::class);

    $porter->import([[
        'type' => 'guide_section', 'id' => 9999, 'parent_id' => $guide->id, 'position' => 2,
        'fields' => ['title' => ['source' => 'Ενότητα', 'source_hash' => TranslationPorter::hash('Ενότητα'), 'translation' => 'Section']],
    ]], 'en');

    expect(GuideSection::find(501)->tr('title', 'en'))->toBe('Section');
});

it('exports array-cast organisation blocks as JSON and tr() decodes the translated array', function () {
    $org = Organization::create([
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published',
        'highlights' => [['icon' => '🐻', 'title' => 'Προστασία Αρκούδας', 'text' => 'Διατήρηση πληθυσμών', 'url' => 'https://example.org']],
        'focus_keywords' => ['αρκούδα', 'λύκος'],
    ]);

    $this->artisan('altaroam:translations-export', ['locale' => 'en', 'file' => $this->file])->assertSuccessful();
    $row = collect(readExport($this->file))->firstWhere(fn ($r) => $r['type'] === 'organization' && $r['id'] === $org->id);
    expect(json_decode($row['fields']['highlights']['source'], true))->toEqual($org->highlights);

    $rows = fillTranslations(readExport($this->file), [
        "organization#{$org->id}.highlights" => json_encode([['icon' => '🐻', 'title' => 'Bear Protection', 'text' => 'Population conservation', 'url' => 'https://example.org']], JSON_PRETTY_PRINT),
        "organization#{$org->id}.focus_keywords" => '["bear", "wolf"]',
    ]);
    file_put_contents($this->file, json_encode($rows));
    $this->artisan('altaroam:translations-import', ['file' => $this->file])->assertSuccessful();

    $org = $org->fresh();
    expect($org->tr('highlights', 'en'))->toEqual([['icon' => '🐻', 'title' => 'Bear Protection', 'text' => 'Population conservation', 'url' => 'https://example.org']])
        ->and($org->tr('focus_keywords', 'en'))->toBe(['bear', 'wolf'])
        ->and($org->tr('highlights', 'el'))->toEqual($org->highlights)
        ->and($org->highlights[0]['title'])->toBe('Προστασία Αρκούδας');
});

it('rejects JSON translations that change the shape, urls or icons', function () {
    $org = Organization::create([
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published',
        'projects' => [['title' => 'Έργο', 'url' => 'https://example.org/a']],
    ])->fresh();
    $source = json_encode($org->projects, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $field = fn ($translation) => ['source' => $source, 'translation' => $translation];
    file_put_contents($this->file, json_encode([
        ['type' => 'organization', 'id' => $org->id, 'fields' => ['projects' => $field('not json')]],
        ['type' => 'organization', 'id' => $org->id, 'fields' => ['projects' => $field('[{"title":"Project","url":"https://evil.example"}]')]],
        ['type' => 'organization', 'id' => $org->id, 'fields' => ['projects' => $field('[{"title":"Project"}]')]],
    ]));

    $this->artisan('altaroam:translations-import', ['file' => $this->file])
        ->expectsOutputToContain('Skipped, invalid: 3')
        ->assertSuccessful();
    expect($org->fresh()->translationFor('en', 'projects'))->toBeNull();
});
