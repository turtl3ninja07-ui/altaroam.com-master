<?php

use App\Models\OsmRun;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RouteRegion;
use App\Models\User;
use App\Services\Osm\Track;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\osm\OsmFake;

beforeEach(function () {
    OsmFake::install();
    Storage::fake('uploads');
    $this->withoutVite();

    $this->attica = RouteRegion::create(['name' => 'Αττικη', 'slug' => 'attiki']);
    // Published route with the same ends and length as relation 9004 → that one is a duplicate
    Storage::disk('uploads')->put('altaroam-gpx/bafi.gpx', OsmFake::gpx());
    $this->published = Route::create(['title' => 'Μπάφι κυκλική', 'slug' => 'bafi', 'status' => 'published', 'start_lat' => 38.17, 'start_lng' => 23.70, 'distance_km' => 2.1]);
    RouteGpxFile::create(['route_id' => $this->published->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/bafi.gpx']);
    $this->published->regions()->attach($this->attica);

    // Relation 9002 was imported before (and the draft deleted by an editor)
    $old = Route::create(['title' => 'Ήδη εισαγμένο', 'slug' => 'idi', 'status' => 'draft', 'meta' => ['import' => ['source' => 'osm', 'osm_relation' => 9002]]]);
    $old->delete();
});

it('creates draft routes with a generated GPX from hiking relations', function () {
    $this->artisan('altaroam:osm-trails')->assertSuccessful();

    $drafts = Route::where('meta->import->source', 'osm')->get();
    expect($drafts)->toHaveCount(1);
    $route = $drafts->first();

    expect($route->status)->toBe('draft')
        ->and($route->source)->toBe('community')
        ->and($route->title)->toBe('Μονοπάτι Μπάφι – Φλαμπούρι')
        ->and($route->slug)->toStartWith('monopati-')
        ->and($route->tr('title', 'en'))->toBe('Bafi – Flambouri trail')
        ->and($route->meta['import'])->toMatchArray([
            'source' => 'osm', 'osm_relation' => 9001, 'network' => 'lwn', 'ref' => 'Π1', 'operator' => 'ΕΟΣ Αχαρνών',
            'website' => 'https://example.org/p1', 'osm_timestamp' => '2025-06-14T08:21:44Z', 'osm_version' => 7,
        ])
        ->and($route->start_lat)->toBe(38.17)
        ->and($route->start_lng)->toBe(23.7)
        ->and($route->distance_km)->toEqualWithDelta(3.6, 0.2)
        ->and($route->regions->pluck('slug')->all())->toBe(['attiki']); // nearest published route

    $gpx = $route->gpx;
    expect($gpx->path)->toBe('altaroam-gpx/osm/relation-9001.gpx')->and($gpx->disk)->toBe('uploads');
    $xml = Storage::disk('uploads')->get($gpx->path);
    expect($xml)->toContain('OpenStreetMap contributors')->toContain('https://www.openstreetmap.org/relation/9001')
        ->and(substr_count($xml, '<trkseg>'))->toBe(3);

    // ways are chained head to tail: the reversed second way now starts where the first ends
    $track = Track::fromGpx($xml);
    expect($track->segments[1][0])->toBe([38.175, 23.71])
        ->and($track->end())->toBe([38.19, 23.73]);

    expect(OsmRun::latest('id')->first()->stats)->toMatchArray([
        'relations' => 4, 'unnamed' => 1, 'already_imported' => 1, 'overlapping' => 1, 'created' => 1,
    ]);
});

it('never re-imports or publishes, and honours --dry-run, --network and --limit', function () {
    $this->artisan('altaroam:osm-trails --dry-run')->assertSuccessful();
    expect(Route::where('meta->import->source', 'osm')->count())->toBe(0)
        ->and(Storage::disk('uploads')->exists('altaroam-gpx/osm/relation-9001.gpx'))->toBeFalse();

    $this->artisan('altaroam:osm-trails --network=lwn --limit=5')->assertSuccessful();
    expect(collect(OsmFake::$queries)->first(fn ($q) => str_contains($q, '"network"~"^(lwn)$"')))->not->toBeNull();

    $this->artisan('altaroam:osm-trails')->assertSuccessful();
    expect(Route::where('meta->import->source', 'osm')->count())->toBe(1)
        ->and(Route::where('meta->import->source', 'osm')->where('status', '!=', 'draft')->count())->toBe(0)
        ->and(OsmRun::latest('id')->first()->stats)->toMatchArray(['already_imported' => 2, 'created' => 0]);
});

it('stops after --limit drafts', function () {
    OsmFake::override('trails_list', [OsmFake::elements('trails_list')[0], OsmFake::elements('trails_list')[3]]);
    Route::query()->update(['status' => 'draft']); // nothing published → 9004 is no longer a duplicate

    $this->artisan('altaroam:osm-trails --limit=1')->assertSuccessful();
    expect(Route::where('meta->import->source', 'osm')->count())->toBe(1);
});

it('lets editors find OSM drafts in the routes list', function () {
    $this->artisan('altaroam:osm-trails')->assertSuccessful();
    $this->actingAs(User::factory()->create(['role' => 'editor']));

    $this->get(route('admin.routes.index', ['origin' => 'osm']))
        ->assertOk()
        ->assertSee('Μονοπάτι Μπάφι – Φλαμπούρι')
        ->assertSee('OSM</span>', false)
        ->assertDontSee('Μπάφι κυκλική');
});
