<?php

use App\Models\ImportLog;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\User;
use App\Services\Imports\Csv;
use App\Services\Imports\RefugeCsv;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->region = RefugeRegion::create(['name' => 'Πελοπόννησος', 'slug' => 'peloponnhsos']);
    $this->refuge = Refuge::create([
        'title' => 'Καταφύγιο Λάκκα Οστρακίνας', 'slug' => 'katafygio-lakka-ostrakinas', 'status' => 'published',
        'refuge_region_id' => $this->region->id, 'mountain' => 'Μαίναλο', 'location' => 'Λάκκα Οστρακίνας',
        'elevation_raw' => '1580', 'elevation_m' => 1580, 'beds_raw' => '40', 'notes' => 'Σε λειτουργία', 'contact_info' => 'Ε.Ο.Σ. Τρίπολης',
    ]);
    $this->refuge->setTranslation('en', 'title', 'Lakka Ostrakinas Refuge');
    $this->editor = User::factory()->create(['role' => 'editor']);
});

function refuge_csv(array $rows, ?array $headers = null): string
{
    $headers ??= ['id', 'title', 'slug', 'region', 'mountain', 'location', 'elevation_m', 'beds', 'status', 'notes', 'contact_info', 'title_en'];

    return Csv::build($headers, array_map(fn ($r) => array_map(fn ($h) => $r[$h] ?? '', $headers), $rows));
}

it('keeps guests and members out', function () {
    $this->get(route('admin.imports.refuges.index'))->assertRedirect();
    $this->get(route('admin.imports.refuges.export'))->assertRedirect();

    $member = User::factory()->create(['role' => 'member']);
    $this->actingAs($member)->get(route('admin.imports.refuges.index'))->assertForbidden();
    $this->actingAs($member)->get(route('admin.imports.refuges.export'))->assertForbidden();
    $this->actingAs($member)->post(route('admin.imports.refuges.preview'), ['csv' => tn_upload('r.csv', refuge_csv([]))])->assertForbidden();
});

it('exports all refuges as UTF-8 CSV with BOM and the expected columns', function () {
    $res = $this->actingAs($this->editor)->get(route('admin.imports.refuges.export'))->assertOk();
    expect($res->headers->get('Content-Type'))->toContain('text/csv')
        ->and($res->headers->get('Content-Disposition'))->toContain('altaroam-refuges-');

    $body = $res->getContent();
    expect(str_starts_with($body, "\xEF\xBB\xBF"))->toBeTrue();
    $rows = Csv::rows($body);
    $expected = ['id', 'title', 'slug', 'region', 'mountain', 'location', 'elevation_m', 'beds', 'status', 'notes', 'contact_info'];
    if (RefugeCsv::hasCoordinates()) {
        array_push($expected, 'latitude', 'longitude');
    }
    $expected[] = 'title_en';
    expect(array_keys($rows[0]))->toBe($expected)
        ->and($rows[0]['id'])->toBe((string) $this->refuge->id)
        ->and($rows[0]['title'])->toBe('Καταφύγιο Λάκκα Οστρακίνας')
        ->and($rows[0]['region'])->toBe('peloponnhsos')
        ->and($rows[0]['elevation_m'])->toBe('1580')
        ->and($rows[0]['beds'])->toBe('40')
        ->and($rows[0]['title_en'])->toBe('Lakka Ostrakinas Refuge');
});

it('previews a diff and applies it after confirmation', function () {
    $csv = refuge_csv([
        ['id' => $this->refuge->id, 'title' => 'Καταφύγιο Λάκκα Οστρακίνας', 'beds' => '45', 'notes' => 'ΔΕΝ ΛΕΙΤΟΥΡΓΕΙ', 'elevation_m' => '1580'],
        ['title' => 'Καταφύγιο Αγίου Πέτρου', 'region' => 'Πελοπόννησος', 'mountain' => 'Πάρνωνας', 'elevation_m' => '1200', 'title_en' => 'Agios Petros Refuge'],
        ['title' => 'καταφυγιο λακκα οστρακινας', 'slug' => ''],  // matched by normalized title → duplicate row
        ['id' => '999999', 'title' => 'Ανύπαρκτο'],
    ]);

    $page = $this->actingAs($this->editor)->post(route('admin.imports.refuges.preview'), ['csv' => tn_upload('refuges.csv', $csv)])
        ->assertOk()->assertSee('Προεπισκόπηση')->assertSee('ΔΕΝ ΛΕΙΤΟΥΡΓΕΙ')->assertSee('Καταφύγιο Αγίου Πέτρου')
        ->assertSee('Δεν υπάρχει καταφύγιο με id 999999');
    $preview = $page->viewData('preview');
    expect($preview['counts'])->toBe(['new' => 1, 'changed' => 1, 'unchanged' => 0, 'errors' => 2])
        ->and($preview['rows'][0]['changes'])->toHaveKeys(['beds_raw', 'notes'])
        ->and($preview['rows'][0]['changes'])->not->toHaveKey('elevation_m');
    // Nothing written yet
    expect($this->refuge->fresh()->beds_raw)->toBe('40')->and(Refuge::count())->toBe(1)->and(ImportLog::count())->toBe(0);

    $this->post(route('admin.imports.refuges.apply'), ['token' => $page->viewData('token'), 'file_name' => 'refuges.csv'])
        ->assertRedirect(route('admin.imports.refuges.index'))->assertSessionHas('success');

    $fresh = $this->refuge->fresh();
    expect($fresh->beds_raw)->toBe('45')->and($fresh->notes)->toBe('ΔΕΝ ΛΕΙΤΟΥΡΓΕΙ')->and($fresh->mountain)->toBe('Μαίναλο');
    $new = Refuge::where('title', 'Καταφύγιο Αγίου Πέτρου')->sole();
    expect($new->status)->toBe('draft')->and($new->refuge_region_id)->toBe($this->region->id)->and($new->region_name)->toBe('Πελοπόννησος')
        ->and($new->elevation_m)->toBe(1200)->and($new->translationFor('en', 'title'))->toBe('Agios Petros Refuge')
        ->and($new->slug)->not->toBe('');

    $log = ImportLog::sole();
    expect($log->type)->toBe('refuges-csv')->and($log->user_id)->toBe($this->editor->id)
        ->and([$log->created_count, $log->updated_count, $log->failed_count])->toBe([1, 1, 2]);
    // The preview token is single use
    $this->post(route('admin.imports.refuges.apply'), ['token' => $page->viewData('token')])->assertSessionHas('error');
});

it('never blanks existing values with empty cells unless clear is ticked', function () {
    $csv = refuge_csv([['id' => $this->refuge->id, 'title' => '', 'mountain' => '', 'notes' => '', 'contact_info' => '', 'title_en' => '']]);

    $preview = app(RefugeCsv::class)->preview($csv);
    expect($preview['counts']['unchanged'])->toBe(1);
    app(RefugeCsv::class)->apply($csv, false, false, $this->editor->id);
    $fresh = $this->refuge->fresh();
    expect($fresh->title)->toBe('Καταφύγιο Λάκκα Οστρακίνας')->and($fresh->mountain)->toBe('Μαίναλο')
        ->and($fresh->notes)->toBe('Σε λειτουργία')->and($fresh->translationFor('en', 'title'))->toBe('Lakka Ostrakinas Refuge');

    // With "clear": optional fields are blanked; the title never is
    app(RefugeCsv::class)->apply($csv, true, false, $this->editor->id);
    $fresh = $this->refuge->fresh();
    expect($fresh->title)->toBe('Καταφύγιο Λάκκα Οστρακίνας')->and($fresh->mountain)->toBeNull()
        ->and($fresh->notes)->toBeNull()->and($fresh->translationFor('en', 'title'))->toBeNull();
});

it('reports unknown regions and creates them only when allowed', function () {
    $csv = refuge_csv([['title' => 'Καταφύγιο Σαμοθράκης', 'region' => 'Θράκη']]);

    $page = $this->actingAs($this->editor)->post(route('admin.imports.refuges.preview'), ['csv' => tn_upload('r.csv', $csv)])
        ->assertOk()->assertSee('Άγνωστη περιοχή «Θράκη»');
    expect($page->viewData('preview')['counts']['errors'])->toBe(1)->and($page->viewData('preview')['unknown_regions'])->toBe(['Θράκη']);
    $this->post(route('admin.imports.refuges.apply'), ['token' => $page->viewData('token')]);
    expect(Refuge::where('title', 'Καταφύγιο Σαμοθράκης')->exists())->toBeFalse()
        ->and(RefugeRegion::where('name', 'Θράκη')->exists())->toBeFalse();

    $page = $this->post(route('admin.imports.refuges.preview'), ['csv' => tn_upload('r.csv', $csv), 'create_regions' => '1'])->assertOk();
    expect($page->viewData('preview')['counts']['new'])->toBe(1);
    $this->post(route('admin.imports.refuges.apply'), ['token' => $page->viewData('token'), 'create_regions' => '1']);
    $region = RefugeRegion::where('name', 'Θράκη')->sole();
    expect(Refuge::where('title', 'Καταφύγιο Σαμοθράκης')->sole()->refuge_region_id)->toBe($region->id);
});

it('rejects a CSV without identifying columns', function () {
    $this->actingAs($this->editor)->from(route('admin.imports.refuges.index'))
        ->post(route('admin.imports.refuges.preview'), ['csv' => tn_upload('r.csv', "foo,bar\n1,2\n")])
        ->assertRedirect(route('admin.imports.refuges.index'))->assertSessionHas('error');
});

it('renders the CSV screen', function () {
    $this->actingAs($this->editor)->get(route('admin.imports.refuges.index'))->assertOk()
        ->assertSee('Εξαγωγή CSV')->assertSee('title_en');
});
