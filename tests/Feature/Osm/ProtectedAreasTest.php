<?php

use App\Models\OsmRun;
use App\Models\ProtectedArea;
use App\Models\Route;
use App\Models\RouteGpxFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\osm\OsmFake;

beforeEach(function () {
    OsmFake::install();
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/bafi.gpx', OsmFake::gpx());

    // Track inside the national park square — and inside the hole of the Natura multipolygon
    $this->bafi = Route::create(['title' => 'Μπάφι κυκλική', 'slug' => 'bafi', 'status' => 'published']);
    RouteGpxFile::create(['route_id' => $this->bafi->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/bafi.gpx']);
    // No GPX: start point only, inside the Natura outline (outside its hole)
    $this->south = Route::create(['title' => 'Νότια Πάρνηθα', 'slug' => 'south', 'status' => 'published', 'start_lat' => 38.05, 'start_lng' => 23.7]);
    // Nowhere near
    $this->crete = Route::create(['title' => 'Φαράγγι', 'slug' => 'crete', 'status' => 'draft', 'start_lat' => 35.3, 'start_lng' => 24.0]);
});

it('stores protected areas with simplified outlines and bounding boxes', function () {
    $this->artisan('altaroam:osm-protected-areas')->assertSuccessful();

    expect(ProtectedArea::count())->toBe(3); // the cultural (protect_class 22) site is skipped
    $park = ProtectedArea::where('osm_type', 'way')->where('osm_id', 11001)->first();
    expect($park->only(['name', 'name_en', 'kind', 'designation', 'protect_class', 'wikidata']))->toBe([
        'name' => 'Εθνικός Δρυμός Πάρνηθας', 'name_en' => 'Parnitha National Park', 'kind' => 'protected_area',
        'designation' => 'national_park', 'protect_class' => '2', 'wikidata' => 'Q1324011',
    ])
        ->and([$park->min_lat, $park->min_lng, $park->max_lat, $park->max_lng])->toBe([38.16, 23.69, 38.19, 23.73])
        ->and($park->geometry)->toHaveCount(1)
        ->and($park->vertex_count)->toBe(5);

    $natura = ProtectedArea::where('osm_id', 11002)->first();
    expect($natura->geometry)->toHaveCount(3)->and($natura->designation)->toBe('Natura 2000 SAC');
    expect(ProtectedArea::where('osm_id', 11003)->value('kind'))->toBe('nature_reserve');
});

it('tags routes whose track or start point lies inside an area', function () {
    $this->artisan('altaroam:osm-protected-areas')->assertSuccessful();

    $links = DB::table('protected_area_route')->join('protected_areas', 'protected_areas.id', '=', 'protected_area_id')
        ->orderBy('route_id')->orderBy('osm_id')->get(['route_id', 'osm_id', 'matched_by'])
        ->map(fn ($r) => [$r->route_id, (int) $r->osm_id, $r->matched_by])->all();

    expect($links)->toBe([
        [$this->bafi->id, 11001, 'track'],   // inside the park; Natura has a hole exactly here
        [$this->south->id, 11002, 'start'],
    ]);
    expect(OsmRun::latest('id')->first()->stats)->toMatchArray(['areas' => 3, 'routes_checked' => 3, 'routes_tagged' => 2, 'links' => 2]);
});

it('is idempotent and drops stale links and areas', function () {
    $this->artisan('altaroam:osm-protected-areas')->assertSuccessful();
    $this->artisan('altaroam:osm-protected-areas')->assertSuccessful();
    expect(ProtectedArea::count())->toBe(3)
        ->and(DB::table('protected_area_route')->count())->toBe(2)
        ->and(OsmRun::latest('id')->first()->stats)->toMatchArray(['created' => 0, 'updated' => 0, 'links_added' => 0, 'links_removed' => 0]);

    // the national park disappears from OSM
    OsmFake::override('protected_list', array_values(array_filter(OsmFake::elements('protected_list'), fn ($el) => $el['id'] !== 11001)));
    OsmFake::override('protected_geom', array_values(array_filter(OsmFake::elements('protected_geom'), fn ($el) => $el['id'] !== 11001)));
    $this->artisan('altaroam:osm-protected-areas')->assertSuccessful();

    expect(ProtectedArea::count())->toBe(2)
        ->and(DB::table('protected_area_route')->where('route_id', $this->bafi->id)->count())->toBe(0);
});

it('re-tags without downloading and writes nothing on a dry run', function () {
    $this->artisan('altaroam:osm-protected-areas --dry-run')->assertSuccessful();
    expect(ProtectedArea::count())->toBe(0);

    $this->artisan('altaroam:osm-protected-areas')->assertSuccessful();
    DB::table('protected_area_route')->delete();
    OsmFake::$queries = [];

    $this->artisan('altaroam:osm-protected-areas --tag-only')->assertSuccessful();
    expect(OsmFake::$queries)->toBe([])
        ->and(DB::table('protected_area_route')->count())->toBe(2);
});
