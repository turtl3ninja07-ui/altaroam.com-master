<?php

use App\Models\ImportLog;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('uploads');
    Storage::fake('local');
    config(['services.ai.provider' => null, 'services.openai.key' => null, 'services.gemini.key' => null]);
    $this->org = Organization::create(['title' => 'Corfu Trail', 'slug' => 'corfu-trail', 'status' => 'published']);
    $this->dir = sys_get_temp_dir().'/tn-cli-'.uniqid();
    mkdir($this->dir.'/sub', 0777, true);
    file_put_contents($this->dir.'/a.gpx', tn_gpx(39.6, 19.9));
    file_put_contents($this->dir.'/sub/b.gpx', tn_gpx(39.5, 19.8));
    file_put_contents($this->dir.'/bad.gpx', 'not xml');
    file_put_contents($this->dir.'/manifest.json', json_encode([['file' => 'a.gpx', 'title' => 'Corfu Trail · Ενότητα 1', 'difficulty' => 'hard']]));
});

afterEach(function () {
    File::deleteDirectory($this->dir);
});

it('dry-runs a trail network import without writing anything', function () {
    $this->artisan('altaroam:import-trail-network', ['organization' => 'corfu-trail', 'path' => $this->dir, '--manifest' => $this->dir.'/manifest.json', '--dry-run' => true, '--no-geo' => true])
        ->expectsOutputToContain('Dry run')
        ->expectsOutputToContain('Would create 2, skip 0 duplicates, 1 failed.')
        ->assertSuccessful();

    expect(Route::count())->toBe(0)->and(ImportLog::count())->toBe(0)
        ->and(Storage::disk('uploads')->allFiles())->toBe([])->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('imports a folder from the CLI', function () {
    $this->artisan('altaroam:import-trail-network', ['organization' => (string) $this->org->id, 'path' => $this->dir, '--manifest' => $this->dir.'/manifest.json', '--no-geo' => true])
        ->expectsOutputToContain('2 created, 0 duplicates skipped, 1 failed')
        ->assertSuccessful();

    $log = ImportLog::sole();
    expect($log->origin)->toBe('cli')->and(Route::where('managed_by_organization_id', $this->org->id)->count())->toBe(2)
        ->and(Route::where('title', 'Corfu Trail · Ενότητα 1')->sole()->difficulty)->toBe('hard');

    // Running it again skips everything as duplicates
    $this->artisan('altaroam:import-trail-network', ['organization' => 'Corfu Trail', 'path' => $this->dir, '--no-geo' => true])
        ->expectsOutputToContain('0 created, 2 duplicates skipped')->assertSuccessful();
});

it('fails clearly for an unknown organization', function () {
    $this->artisan('altaroam:import-trail-network', ['organization' => 'nope', 'path' => $this->dir])->assertFailed();
});

it('exports and dry-run imports refuges from the CLI', function () {
    $refuge = Refuge::create(['title' => 'Καταφύγιο Α', 'slug' => 'katafygio-a', 'status' => 'published', 'beds_raw' => '10']);
    $file = $this->dir.'/refuges.csv';

    $this->artisan('altaroam:refuges-csv', ['action' => 'export', 'file' => $file])->expectsOutputToContain('Wrote 1 refuges')->assertSuccessful();
    expect(file_get_contents($file))->toStartWith("\xEF\xBB\xBF");

    file_put_contents($file, str_replace(',10,', ',12,', file_get_contents($file)));
    $this->artisan('altaroam:refuges-csv', ['action' => 'import', 'file' => $file, '--dry-run' => true])
        ->expectsOutputToContain('changed: 1')->expectsOutputToContain('Dry run')->assertSuccessful();
    expect($refuge->fresh()->beds_raw)->toBe('10')->and(ImportLog::count())->toBe(0);

    $this->artisan('altaroam:refuges-csv', ['action' => 'import', 'file' => $file])->expectsOutputToContain('1 updated')->assertSuccessful();
    expect($refuge->fresh()->beds_raw)->toBe('12')->and(ImportLog::sole()->origin)->toBe('cli');
});
