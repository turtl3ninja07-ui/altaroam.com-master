<?php

use App\Models\Place;
use App\Models\Route;
use App\Support\Discovery\Nearby;
use Tests\Fixtures\osm\OsmFake;

beforeEach(function () {
    $node = fn (int $id, string $place, string $name, float $lat, float $lng, array $tags = []) => ['type' => 'node', 'id' => $id, 'lat' => $lat, 'lon' => $lng, 'tags' => ['place' => $place, 'name' => $name] + $tags];
    OsmFake::install(['places' => [
        $node(1, 'village', 'Καστανερή', 40.99, 22.36, ['name:en' => 'Kastaneri', 'population' => '120']),
        $node(2, 'town', 'Γουμένισσα', 40.95, 22.45),
        $node(3, 'hamlet', 'Μικρό', 40.98, 22.35), // hamlets are not imported
        $node(4, 'village', 'Πολύ μακριά', 41.5, 22.36),
    ]]);

    $this->route = Route::create(['title' => 'Γκόλα Τσούκα', 'slug' => 'gkola', 'status' => 'published', 'start_lat' => 40.984, 'start_lng' => 22.356]);
});

it('imports villages and towns around route starts, idempotently', function () {
    $this->artisan('altaroam:osm-places')->assertSuccessful();
    $this->artisan('altaroam:osm-places')->assertSuccessful();

    expect(Place::orderBy('osm_id')->pluck('name')->all())->toBe(['Καστανερή', 'Γουμένισσα', 'Πολύ μακριά'])
        ->and(Place::where('osm_id', 1)->first()->only(['place', 'name_en', 'population']))->toBe(['place' => 'village', 'name_en' => 'Kastaneri', 'population' => 120])
        ->and(collect(OsmFake::$queries)->last())->toContain('around:20000,40.984000,22.356000')->toContain('out body;');
});

it('lists the closest places within the radius on the route page', function () {
    $this->artisan('altaroam:osm-places')->assertSuccessful();

    $villages = Nearby::forRoute($this->route->fresh())['villages'];

    expect(collect($villages)->pluck('name')->all())->toBe(['Καστανερή', 'Γουμένισσα']) // 41.5 is ~57 km away
        ->and($villages[0]['km'])->toBeLessThan(1.5);

    app()->setLocale('en');
    expect(Nearby::villageName($villages[0]))->toBe('Kastaneri')
        ->and(Nearby::villageName($villages[1]))->toBe('Γουμένισσα');
});
