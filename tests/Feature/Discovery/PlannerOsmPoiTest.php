<?php

use App\Models\PlannerOsmPoi;
use App\Services\Osm\OverpassClient;
use App\Support\Discovery\PlannerOsmPoiImporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
});

function osmNode(int $id, float $lat, float $lng, array $tags): array
{
    return ['type' => 'node', 'id' => $id, 'lat' => $lat, 'lon' => $lng, 'tags' => $tags];
}

it('keeps drinkable water, viewpoints, huts, peaks and caves, and leaves out water marked not drinkable', function () {
    $at = Carbon::parse('2026-12-20 10:00');
    $row = fn (array $el) => PlannerOsmPoiImporter::row($el, $at);

    expect($row(osmNode(1, 37.5, 22.1, ['amenity' => 'drinking_water', 'name' => 'Βρύση', 'name:en' => 'Fountain'])))
        ->toMatchArray(['osm_type' => 'n', 'osm_id' => 1, 'kind' => 'water', 'sub' => 'drinking_water', 'name' => 'Βρύση', 'name_en' => 'Fountain', 'seasonal' => false])
        ->and($row(osmNode(2, 37.5, 22.1, ['natural' => 'spring', 'seasonal' => 'yes']))['seasonal'])->toBeTrue()
        ->and($row(osmNode(3, 37.5, 22.1, ['man_made' => 'water_tap']))['sub'])->toBe('water_tap')
        ->and($row(osmNode(4, 37.5, 22.1, ['natural' => 'spring', 'drinking_water' => 'no'])))->toBeNull()
        ->and($row(osmNode(5, 37.5, 22.1, ['man_made' => 'water_well'])))->toBeNull()
        ->and($row(osmNode(6, 37.5, 22.1, ['tourism' => 'viewpoint']))['kind'])->toBe('viewpoint')
        ->and($row(osmNode(7, 37.5, 22.1, ['tourism' => 'alpine_hut']))['sub'])->toBe('alpine_hut')
        ->and($row(osmNode(8, 37.5, 22.1, ['natural' => 'peak', 'ele' => '2.917 m'])))->toMatchArray(['kind' => 'peak', 'ele' => 2917])
        ->and($row(osmNode(9, 37.5, 22.1, ['natural' => 'peak', 'ele' => '1981']))['ele'])->toBe(1981)
        ->and($row(osmNode(10, 37.5, 22.1, ['natural' => 'cave_entrance']))['kind'])->toBe('cave')
        ->and($row(['type' => 'way', 'id' => 11, 'center' => ['lat' => 38.0, 'lon' => 23.0], 'tags' => ['tourism' => 'wilderness_hut']]))
        ->toMatchArray(['osm_type' => 'w', 'lat' => 38.0, 'lng' => 23.0, 'kind' => 'hut']);
});

it('imports Greece tile by tile with pauses, and removes points gone from OSM only after a full run', function () {
    PlannerOsmPoi::create(['osm_type' => 'n', 'osm_id' => 999, 'kind' => 'water', 'lat' => 38, 'lng' => 22, 'fetched_at' => now()->subWeek()]);
    $calls = 0;
    Http::fake(['*' => function () use (&$calls) {
        $calls++;

        return Http::response(['elements' => $calls === 6 ? [osmNode(100, 37.5, 22.1, ['amenity' => 'drinking_water']), osmNode(101, 37.6, 22.2, ['tourism' => 'viewpoint'])] : []]);
    }]);

    $stats = (new PlannerOsmPoiImporter(new OverpassClient(['min_interval' => 0])))->run(fn () => null);

    expect($calls)->toBe(16)
        ->and($stats)->toMatchArray(['tiles' => 16, 'points' => 2, 'by_kind' => ['viewpoint' => 1, 'water' => 1], 'failed_tiles' => 0, 'removed' => 1])
        ->and(PlannerOsmPoi::pluck('osm_id')->sort()->values()->all())->toBe([100, 101]);
    Sleep::assertSleptTimes(15);
    Http::assertSent(fn ($request) => str_contains($request['data'], 'nwr["natural"="spring"](34.7,19.3,36.5,22)') && str_contains($request['data'], 'out center tags'));
});

it('keeps old points when a tile fails', function () {
    PlannerOsmPoi::create(['osm_type' => 'n', 'osm_id' => 999, 'kind' => 'water', 'lat' => 38, 'lng' => 22, 'fetched_at' => now()->subWeek()]);
    Http::fake(['*' => Http::response('bad request', 400)]);

    $stats = (new PlannerOsmPoiImporter(new OverpassClient(['min_interval' => 0, 'fallback_urls' => []])))->run(fn () => null, [1, 2]);

    expect($stats)->toMatchArray(['tiles' => 0, 'failed_tiles' => 2, 'removed' => 0])
        ->and(PlannerOsmPoi::count())->toBe(1);
});

it('serves the points of a box to the planner, and refuses boxes that are too large', function () {
    PlannerOsmPoi::create(['osm_type' => 'n', 'osm_id' => 1, 'kind' => 'water', 'sub' => 'spring', 'name' => 'Πηγή', 'lat' => 37.55, 'lng' => 22.08, 'seasonal' => true, 'fetched_at' => now()]);
    PlannerOsmPoi::create(['osm_type' => 'w', 'osm_id' => 2, 'kind' => 'hut', 'sub' => 'alpine_hut', 'name_en' => 'Refuge', 'ele' => 1500, 'lat' => 37.60, 'lng' => 22.10, 'fetched_at' => now()]);
    PlannerOsmPoi::create(['osm_type' => 'n', 'osm_id' => 3, 'kind' => 'peak', 'lat' => 40.0, 'lng' => 22.0, 'fetched_at' => now()]);

    $data = $this->getJson('/trips/plan-v2/api/osm/pois?bbox=37.5,22,37.7,22.2')->assertOk()->json('data');

    expect(collect($data)->sortBy(0)->values()->all())->toEqual([
        ['n1', 'water', 'spring', 37.55, 22.08, 'Πηγή', null, 1],
        ['w2', 'hut', 'alpine_hut', 37.6, 22.1, 'Refuge', 1500, 0],
    ]);
    $this->getJson('/trips/plan-v2/api/osm/pois?bbox=37,22,40,23')->assertStatus(422);
    $this->getJson('/trips/plan-v2/api/osm/pois?bbox=bad')->assertStatus(422);
});
