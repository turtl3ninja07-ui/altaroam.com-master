<?php

use App\Models\PlannerLongTrail;
use App\Models\PlannerOsmTrail;
use App\Services\Osm\OverpassClient;
use App\Support\Discovery\PlannerOsmCatalog;
use App\Support\Discovery\PlannerOsmImporter;
use Illuminate\Support\Carbon;

/** An OSM route row with a short line starting at ($lat, $lng). */
function osmTrail(int $id, float $lat, float $lng, array $attributes = []): PlannerOsmTrail
{
    $line = [[$lng, $lat], [$lng + 0.01, $lat + 0.01], [$lng + 0.02, $lat + 0.01]];

    return PlannerOsmTrail::create(array_merge([
        'osm_id' => $id, 'name' => "Μονοπάτι {$id}", 'length_km' => 2.5,
        'center_lat' => $lat + 0.01, 'center_lng' => $lng + 0.01,
        'min_lat' => $lat, 'min_lng' => $lng, 'max_lat' => $lat + 0.01, 'max_lng' => $lng + 0.02,
        'geometry' => [$line], 'fetched_at' => now(),
    ], $attributes));
}

/** An Overpass relation with one way member per [lat, lng] list. */
function osmRelation(int $id, array $ways, array $tags = [], array $relations = []): array
{
    $members = array_map(fn ($points) => ['type' => 'way', 'ref' => 1, 'role' => '', 'geometry' => array_map(fn ($p) => ['lat' => $p[0], 'lon' => $p[1]], $points)], $ways);
    foreach ($relations as $ref) {
        $members[] = ['type' => 'relation', 'ref' => $ref, 'role' => ''];
    }

    return ['type' => 'relation', 'id' => $id, 'timestamp' => '2026-11-01T10:00:00Z', 'tags' => $tags + ['type' => 'route', 'route' => 'hiking'], 'members' => $members];
}

beforeEach(fn () => PlannerOsmCatalog::forget());

it('seeds the nine long-distance trails chosen for the planner', function () {
    expect(PlannerLongTrail::orderBy('sort')->pluck('slug')->all())->toBe([
        'corfu-trail', 'long-pelion-trail', 'andros-route', 'menalon-trail', 'nestos-rodopi-trail', 'e4', 'e6', 'epirus-trail', 'pindus-trail',
    ]);
});

it('lists OSM routes for the map circles without their lines, marking long-distance stages', function () {
    osmTrail(19773428, 37.55, 22.07);                                   // Menalon stage (listed by id)
    osmTrail(11202901, 41.10, 24.80, ['name' => 'Nestos-Rodopi Trail: Γαλάνη – Κρωμνικό']); // by name pattern
    osmTrail(555, 39.60, 20.80, ['operator' => 'Τοπικός σύλλογος']);
    osmTrail(556, 39.70, 20.90, ['center_lat' => null, 'geometry' => null]); // no geometry: not on the map

    $json = $this->getJson('/trips/plan-v2/api/osm/index')->assertOk()->json();

    $byId = collect($json['data'])->keyBy('id');
    expect($byId->keys()->sort()->values()->all())->toBe([555, 11202901, 19773428])
        ->and($byId[19773428]['long'])->toBe('menalon-trail')
        ->and($byId[11202901]['long'])->toBe('nestos-rodopi-trail')
        ->and($byId[555])->not->toHaveKey('long')
        ->and($byId[555])->not->toHaveKey('geometry')
        ->and($byId[555]['c'])->toEqual([39.61, 20.81]);

    $long = collect($json['long'])->keyBy('slug');
    expect($long['menalon-trail']['stages'])->toBe(1)
        ->and($long['menalon-trail']['stages_with_lines'])->toBe(1)
        ->and($long['epirus-trail']['stages'])->toBe(0);
});

it('serves the lines of the routes in the visible area only', function () {
    osmTrail(1, 39.60, 20.80);
    osmTrail(2, 37.00, 22.00);

    $data = $this->getJson('/trips/plan-v2/api/osm/lines?bbox=39.5,20.7,39.7,20.9')->assertOk()->json('data');
    expect(array_keys($data))->toBe([1])
        ->and($data['1'][0][0])->toEqual([20.8, 39.6]);

    $this->getJson('/trips/plan-v2/api/osm/lines?bbox=30,10,40,30')->assertStatus(422);
    $this->getJson('/trips/plan-v2/api/osm/lines?bbox=nonsense')->assertStatus(422);
});

it('serves one route and the ordered stages of a long-distance trail', function () {
    foreach ([19773490, 19773428] as $i => $id) {
        osmTrail($id, 37.5 + $i / 10, 22.0);
    }

    $this->getJson('/trips/plan-v2/api/osm/trails/19773428')->assertOk()->assertJsonPath('data.geometry.type', 'MultiLineString');
    $this->getJson('/trips/plan-v2/api/osm/trails/42')->assertNotFound();

    $json = $this->getJson('/trips/plan-v2/api/long/menalon-trail/trails')->assertOk()->json();
    expect(collect($json['data'])->pluck('id')->all())->toBe([19773428, 19773490])   // the trail's own order
        ->and($json['trail']['website'])->toBe('https://menalontrail.eu/activities/tmimata/');
    $this->getJson('/trips/plan-v2/api/long/unknown/trails')->assertNotFound();
});

it('counts the member relations of a listed superroute as its stages', function () {
    PlannerLongTrail::where('slug', 'e4')->update(['osm_relation_ids' => json_encode([900])]);
    osmTrail(900, 38.0, 22.0, ['geometry' => null, 'center_lat' => null, 'member_relation_ids' => [901, 902]]);
    osmTrail(901, 38.1, 22.1);
    osmTrail(902, 38.2, 22.2);

    expect(PlannerOsmCatalog::stageIds(PlannerLongTrail::where('slug', 'e4')->first()))->toBe([900, 901, 902])
        ->and(PlannerOsmCatalog::membership())->toMatchArray([901 => 'e4', 902 => 'e4']);
});

it('stores a relation as joined, simplified lines with its length and box', function () {
    $importer = new PlannerOsmImporter(new OverpassClient);
    $at = Carbon::parse('2026-12-18 10:00');

    $ways = [
        [[40.000, 22.000], [40.001, 22.001], [40.002, 22.002]],
        [[40.002, 22.002], [40.003, 22.003]],          // touches the first: joined into one line
        [[40.100, 22.100], [40.101, 22.101]],          // far away: a second line
    ];
    expect($importer->save(osmRelation(77, $ways, ['name' => 'Δοκιμή', 'network' => 'lwn', 'website' => 'javascript:alert(1)']), $at))->toBeTrue();

    $trail = PlannerOsmTrail::where('osm_id', 77)->first();
    expect($trail->name)->toBe('Δοκιμή')
        ->and($trail->website)->toBeNull()
        ->and($trail->geometry)->toHaveCount(2)
        ->and($trail->geometry[0][0])->toEqual([22.0, 40.0])
        ->and($trail->length_km)->toBeGreaterThan(0.5)->toBeLessThan(0.7)
        ->and([$trail->min_lat, $trail->max_lat])->toEqual([40.0, 40.101]);

    // a superroute without ways keeps its stages, without a line
    expect($importer->save(osmRelation(78, [], ['name' => 'E4'], [77]), $at))->toBeFalse();
    expect(PlannerOsmTrail::where('osm_id', 78)->first()->member_relation_ids)->toBe([77]);
});
