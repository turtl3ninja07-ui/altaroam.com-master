<?php

use App\Jobs\ProcessTrailNetworkImport;
use App\Models\ImportLog;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use App\Services\Imports\TrailNetworkImporter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Storage::fake('uploads');
    Storage::fake('local');
    config(['services.ai.provider' => null, 'services.openai.key' => null, 'services.gemini.key' => null]);
    $this->org = Organization::create(['title' => 'Menalon Trail', 'slug' => 'menalon-trail', 'status' => 'published']);
    $this->editor = User::factory()->create(['role' => 'editor']);
});

it('keeps guests and members out', function () {
    $this->get(route('admin.imports.trail-network.index'))->assertRedirect();

    $member = User::factory()->create(['role' => 'member']);
    $this->actingAs($member)->get(route('admin.imports.trail-network.index'))->assertForbidden();
    $this->actingAs($member)->post(route('admin.imports.trail-network.store'), [
        'organization_id' => $this->org->id, 'files' => [tn_upload('a.gpx', tn_gpx())],
    ])->assertForbidden();
    expect(Route::count())->toBe(0);
});

it('renders the import screen for editors', function () {
    $this->actingAs($this->editor)->get(route('admin.imports.trail-network.index'))
        ->assertOk()->assertSee('Εισαγωγή δικτύου μονοπατιών')->assertSee('Menalon Trail')->assertSee('GEMINI_API_KEY');
});

it('imports several GPX files as draft official routes of the organization', function () {
    $manifest = "file;title;difficulty;network;ref;official_source_url;title_en\n"
        ."stemnitsa-dimitsana.gpx;Στεμνίτσα – Δημητσάνα;Μέτρια;Menalon Trail;M2;https://menalontrail.eu/;Stemnitsa – Dimitsana\n";

    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), [
        'organization_id' => $this->org->id,
        'files' => [tn_upload('stemnitsa-dimitsana.gpx', tn_gpx(37.60, 22.20)), tn_upload('vytina.gpx', tn_gpx(37.70, 22.30, 30, 'Βυτίνα – Νυμφασία'))],
        'manifest' => tn_upload('manifest.csv', $manifest),
        'trail_status' => 'open',
        'geo' => '0',
    ])->assertRedirect();

    $log = ImportLog::sole();
    expect($log->status)->toBe('done')->and($log->created_count)->toBe(2)->and($log->failed_count)->toBe(0)
        ->and($log->user_id)->toBe($this->editor->id)->and($log->organization_id)->toBe($this->org->id);

    $routes = Route::with(['partners', 'gpx'])->orderBy('id')->get();
    expect($routes)->toHaveCount(2);
    foreach ($routes as $route) {
        expect($route->status)->toBe('draft')
            ->and($route->source)->toBe('official')
            ->and($route->managed_by_organization_id)->toBe($this->org->id)
            ->and($route->partners->pluck('id')->all())->toBe([$this->org->id])
            ->and($route->trail_status)->toBe('open')
            ->and($route->meta['import']['source'])->toBe('network-import')
            ->and($route->meta['import']['batch'])->toBe($log->batch)
            ->and((float) $route->distance_km)->toBeGreaterThan(1)
            ->and($route->start_lat)->not->toBeNull()
            ->and($route->gpx)->not->toBeNull();
        Storage::disk('uploads')->assertExists($route->gpx->path);
    }

    [$first, $second] = $routes;
    expect($first->title)->toBe('Στεμνίτσα – Δημητσάνα')
        ->and($first->difficulty)->toBe('moderate')
        ->and($first->official_source_url)->toBe('https://menalontrail.eu/')
        ->and($first->meta['import']['file'])->toBe('stemnitsa-dimitsana.gpx')
        ->and($first->meta['import']['ref'])->toBe('M2')
        ->and($first->translationFor('en', 'title'))->toBe('Stemnitsa – Dimitsana')
        ->and($second->title)->toBe('Βυτίνα – Νυμφασία')   // from the GPX <trk><name>
        ->and($second->difficulty)->not->toBeNull();        // Trail Intelligence suggestion

    // Staging folder removed, results page lists both files
    expect(Storage::disk('local')->allFiles('imports'))->toBe([]);
    $this->get(route('admin.imports.trail-network.show', $log->id))->assertOk()
        ->assertSee('stemnitsa-dimitsana.gpx')->assertSee('vytina.gpx');
});

it('can create the managing organization on the fly', function () {
    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), [
        'new_organization' => 'Andros Routes', 'files' => [tn_upload('a.gpx', tn_gpx())],
    ])->assertRedirect();

    $org = Organization::where('title', 'Andros Routes')->sole();
    expect($org->status)->toBe('draft')->and(Route::sole()->managed_by_organization_id)->toBe($org->id);
});

it('reports invalid GPX files without stopping the batch', function () {
    $noCreator = str_replace(' creator="AltaRoam test"', '', tn_gpx(37.9, 22.5));

    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), [
        'organization_id' => $this->org->id,
        'files' => [tn_upload('broken.gpx', '<gpx><nope'), tn_upload('no-creator.gpx', $noCreator), tn_upload('good.gpx', tn_gpx()), tn_upload('notes.txt', 'hello')],
    ])->assertRedirect();

    $log = ImportLog::sole();
    expect($log->status)->toBe('done')->and($log->created_count)->toBe(1)->and($log->failed_count)->toBe(3)
        ->and(Route::count())->toBe(1);
    $byFile = collect($log->results)->keyBy('file');
    expect($byFile['broken.gpx']['status'])->toBe('failed')
        ->and($byFile['broken.gpx']['reason'])->toContain('Μη έγκυρο GPX')
        ->and($byFile['no-creator.gpx']['status'])->toBe('failed')
        ->and($byFile['notes.txt']['reason'])->toContain('.gpx')
        ->and($byFile['good.gpx']['status'])->toBe('created');
});

it('skips duplicates by file hash and by start/end/length', function () {
    $existing = Route::create([
        'title' => 'Υπάρχουσα', 'slug' => 'yparxousa', 'status' => 'published',
        'start_lat' => 38.000000, 'start_lng' => 22.000000, 'end_point' => '37.982600, 21.985500', 'distance_km' => 2.31,
    ]);
    $same = tn_gpx(38.0002, 22.0001);   // ~25 m away, same shape → same end and length

    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), [
        'organization_id' => $this->org->id,
        'files' => [tn_upload('near.gpx', $same), tn_upload('one.gpx', tn_gpx(37.5, 22.9)), tn_upload('one-again.gpx', tn_gpx(37.5, 22.9))],
    ]);

    $results = collect(ImportLog::sole()->results)->keyBy('file');
    expect($results['near.gpx']['status'])->toBe('skipped')
        ->and($results['near.gpx']['route_id'])->toBe($existing->id)
        ->and($results['one.gpx']['status'])->toBe('created')
        ->and($results['one-again.gpx']['status'])->toBe('skipped')
        ->and($results['one-again.gpx']['reason'])->toContain('Ίδιο GPX')
        ->and(Route::count())->toBe(2);
});

it('expands zip archives and ignores non-GPX entries', function () {
    $zip = tn_zip('network.zip', [
        'network/E1.gpx' => tn_gpx(37.1, 22.1),
        'network/E2.gpx' => tn_gpx(37.2, 22.2),
        '__MACOSX/network/._E1.gpx' => 'junk',
        'README.txt' => 'readme',
    ]);

    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), [
        'organization_id' => $this->org->id, 'files' => [$zip],
    ]);

    $log = ImportLog::sole();
    expect($log->created_count)->toBe(2)->and($log->failed_count)->toBe(0)
        ->and(collect($log->results)->pluck('file')->sort()->values()->all())->toBe(['E1.gpx', 'E2.gpx']);
});

it('queues large batches and reports progress as JSON', function () {
    Queue::fake();
    $files = collect(range(1, 4))->map(fn ($i) => tn_upload("t{$i}.gpx", tn_gpx(37 + $i / 10, 22 + $i / 10)))->all();

    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), ['organization_id' => $this->org->id, 'files' => $files])
        ->assertRedirect();

    $log = ImportLog::sole();
    Queue::assertPushed(ProcessTrailNetworkImport::class, fn ($job) => $job->importLogId === $log->id);
    expect($log->status)->toBe('pending')->and(Route::count())->toBe(0);
    $this->getJson(route('admin.imports.trail-network.status', $log->id))->assertOk()
        ->assertJson(['status' => 'pending', 'total' => 4, 'processed' => 0, 'finished' => false]);

    (new ProcessTrailNetworkImport($log->id))->handle(app(TrailNetworkImporter::class));

    $this->getJson(route('admin.imports.trail-network.status', $log->id))->assertOk()
        ->assertJson(['status' => 'done', 'total' => 4, 'processed' => 4, 'created' => 4, 'percent' => 100, 'finished' => true])
        ->assertJsonCount(4, 'results');
    $this->get(route('admin.imports.trail-network.show', $log->id))->assertOk()->assertSee('importProgress', false);
});

it('suggests a route region from the reverse-geocoded region name', function () {
    $region = RouteRegion::create(['name' => 'Πελοπόννησος', 'slug' => 'peloponnisos']);
    RouteRegion::create(['name' => 'Κεντρική Μακεδονία', 'slug' => 'kentriki-makedonia']);

    $importer = app(TrailNetworkImporter::class);
    expect($importer->suggestRegion(['region' => 'Περιφέρεια Πελοποννήσου', 'regional_unit' => 'Περιφερειακή Ενότητα Αρκαδίας'])?->id)->toBe($region->id)
        ->and($importer->suggestRegion(['region' => 'Ήπειρος']))->toBeNull();
});

it('uses the online Trail Intelligence analysis for location, region and landmarks', function () {
    Sleep::fake();
    $region = RouteRegion::create(['name' => 'Πελοπόννησος', 'slug' => 'peloponnisos']);
    Http::fake([
        'nominatim.openstreetmap.org/*' => Http::response([
            'display_name' => 'Στεμνίτσα, Αρκαδία',
            'address' => ['village' => 'Στεμνίτσα', 'municipality' => 'Δήμος Γορτυνίας', 'state_district' => 'Περιφερειακή Ενότητα Αρκαδίας', 'state' => 'Περιφέρεια Πελοποννήσου', 'country' => 'Ελλάς'],
        ]),
        '*' => Http::response(['elements' => [
            ['type' => 'node', 'id' => 1, 'lat' => 37.595, 'lon' => 22.196, 'tags' => ['natural' => 'peak', 'name' => 'Κορυφή Αγίου Ηλία', 'ele' => '1200']],
        ]]),
    ]);

    $this->actingAs($this->editor)->post(route('admin.imports.trail-network.store'), [
        'organization_id' => $this->org->id, 'files' => [tn_upload('m1.gpx', tn_gpx())], 'geo' => '1',
    ]);

    $route = Route::with('regions')->sole();
    expect($route->location)->toContain('Στεμνίτσα')
        ->and($route->regions->pluck('id')->all())->toBe([$region->id])
        ->and($route->meta['import']['suggestions']['region'])->toBe('Πελοπόννησος')
        ->and($route->duration_raw)->not->toBeNull();
});
