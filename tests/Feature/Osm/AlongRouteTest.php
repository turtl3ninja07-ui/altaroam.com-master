<?php

use App\Mobile\Payloads\RoutePayload;
use App\Models\OsmRun;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RoutePoi;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\osm\OsmFake;

beforeEach(function () {
    OsmFake::install();
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/bafi.gpx', OsmFake::gpx());

    $this->route = Route::create(['title' => 'Μπάφι κυκλική', 'slug' => 'bafi', 'status' => 'published']);
    RouteGpxFile::create(['route_id' => $this->route->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/bafi.gpx']);
    // a draft with GPX is ignored unless asked for explicitly
    $this->draft = Route::create(['title' => 'Πρόχειρη', 'slug' => 'draft-route', 'status' => 'draft']);
    RouteGpxFile::create(['route_id' => $this->draft->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/bafi.gpx']);

    $this->manual = WaterPoint::create(['route_id' => $this->route->id, 'title' => 'Βρύση στο πάρκινγκ', 'point_type' => 'fountain',
        'latitude' => 38.1699, 'longitude' => 23.6999, 'notes' => 'Από τον συντάκτη', 'status' => 'published', 'sort' => 0]);
    $this->appPoint = WaterPoint::create(['route_id' => $this->route->id, 'title' => 'Από την εφαρμογή', 'point_type' => 'spring',
        'latitude' => 38.176, 'longitude' => 23.712, 'status' => 'pending', 'source' => 'app']);
});

it('imports water points within the buffer, ordered along the track', function () {
    $this->artisan('altaroam:osm-water')->assertSuccessful();

    $osm = WaterPoint::where('source', 'osm')->orderBy('sort')->get();
    expect($osm->pluck('osm_id')->all())->toBe([6002, 6005, 6001, 6003]) // 6004 is ~1.9 km away
        ->and($osm->pluck('route_id')->unique()->all())->toBe([$this->route->id])
        ->and($osm->pluck('title')->all())->toBe(['Βρύση πόσιμου νερού', 'Βρύση', 'Πηγή Κιθάρα', 'Old well'])
        ->and($osm->pluck('point_type')->all())->toBe(['drinking_water', 'water_tap', 'spring', 'water_well'])
        ->and($osm->pluck('status')->unique()->all())->toBe(['published'])
        ->and($osm[2]->notes)->toContain('Πόσιμο')->toContain('Εποχιακή')->toContain('© OpenStreetMap contributors')
        ->and($osm[1]->notes)->toContain('Μη πόσιμο')
        ->and($osm[1]->osm_type)->toBe('way');
    expect($osm[2]->sort)->toBeGreaterThan(900)->toBeLessThan(1150); // middle of a ~2.07 km track

    // feeds the mobile payload unchanged
    $payload = RoutePayload::waterPoints($this->route->id);
    expect(collect($payload)->pluck('name'))->toContain('Πηγή Κιθάρα')->toContain('Βρύση στο πάρκινγκ');
});

it('is idempotent and never touches manual or app points', function () {
    $this->artisan('altaroam:osm-water')->assertSuccessful();
    $this->artisan('altaroam:osm-water')->assertSuccessful();

    expect(WaterPoint::where('source', 'osm')->count())->toBe(4)
        ->and(WaterPoint::count())->toBe(6)
        ->and(OsmRun::latest('id')->first()->stats)->toMatchArray(['created' => 0, 'updated' => 0, 'unchanged' => 4, 'removed' => 0]);

    expect($this->manual->fresh()->only(['title', 'notes', 'sort', 'status', 'source']))
        ->toBe(['title' => 'Βρύση στο πάρκινγκ', 'notes' => 'Από τον συντάκτη', 'sort' => 0, 'status' => 'published', 'source' => 'manual'])
        ->and($this->appPoint->fresh()->status)->toBe('pending');
});

it('keeps an editor decision and retires points that left OSM', function () {
    $this->artisan('altaroam:osm-water')->assertSuccessful();
    $spring = WaterPoint::where('osm_id', 6001)->first();
    $spring->update(['status' => 'rejected']);
    $well = WaterPoint::where('osm_id', 6003)->first();
    WaterReport::create(['water_point_id' => $well->id, 'status' => 'flowing', 'moderation_status' => 'published']);

    // next run: the well and the tap are gone from OSM
    OsmFake::override('water', array_filter(OsmFake::elements('water'), fn ($el) => ! in_array($el['id'], [6003, 6005], true)));
    $this->artisan('altaroam:osm-water')->assertSuccessful();

    expect($spring->fresh()->status)->toBe('rejected')      // not re-published
        ->and($well->fresh()->status)->toBe('rejected')     // has reports: hidden, not deleted
        ->and(WaterPoint::where('osm_id', 6005)->exists())->toBeFalse()
        ->and($this->manual->fresh())->not->toBeNull();
});

it('supports a single route, a custom buffer and dry runs', function () {
    $this->artisan('altaroam:osm-water draft-route --dry-run')->assertSuccessful();
    expect(WaterPoint::where('source', 'osm')->count())->toBe(0);

    $this->artisan('altaroam:osm-water', ['route' => $this->draft->id, '--buffer' => 12])->assertSuccessful();
    // within 12 m: the drinking water (4.7 m off the track) and the well (9.4 m), not the tap (14.1 m)
    expect(WaterPoint::where('route_id', $this->draft->id)->orderBy('sort')->pluck('osm_id')->all())->toBe([6002, 6003])
        ->and(WaterPoint::where('route_id', $this->route->id)->where('source', 'osm')->count())->toBe(0);
});

it('imports peaks and POIs along the track', function () {
    $this->artisan('altaroam:osm-pois')->assertSuccessful();

    $pois = RoutePoi::where('route_id', $this->route->id)->orderBy('distance_along_m')->get();
    // unnamed peak 7002 dropped; far peak 7005 outside the 250 m buffer; the hut uses the larger hut buffer
    expect($pois->pluck('osm_id')->all())->toBe([7006, 7007, 7001, 7004, 7003])
        ->and($pois->pluck('type')->all())->toBe(['saddle', 'cave_entrance', 'peak', 'alpine_hut', 'viewpoint'])
        ->and($pois[2]->only(['name', 'name_en', 'ele']))->toBe(['name' => 'Όρνιο', 'name_en' => 'Ornio', 'ele' => 1350])
        ->and($pois[4]->name)->toBeNull();

    $this->artisan('altaroam:osm-pois')->assertSuccessful();
    expect(RoutePoi::count())->toBe(5);

    OsmFake::override('pois', array_filter(OsmFake::elements('pois'), fn ($el) => $el['id'] !== 7007));
    $this->artisan('altaroam:osm-pois bafi')->assertSuccessful();
    expect(RoutePoi::pluck('osm_id')->sort()->values()->all())->toBe([7001, 7003, 7004, 7006]);
});

it('skips routes whose GPX cannot be read', function () {
    Storage::disk('uploads')->put('altaroam-gpx/bafi.gpx', 'not xml');
    $this->artisan('altaroam:osm-water')->assertSuccessful();

    expect(OsmRun::latest('id')->first()->stats)->toMatchArray(['routes' => 1, 'skipped' => 1, 'created' => 0]);
    expect(OsmFake::$queries)->toBe([]);
});
