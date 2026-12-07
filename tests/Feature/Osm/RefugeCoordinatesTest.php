<?php

use App\Models\OsmRun;
use App\Models\Refuge;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Fixtures\osm\OsmFake;

beforeEach(function () {
    OsmFake::install();
    $this->withoutVite();

    $make = fn (array $attributes) => Refuge::create($attributes + ['status' => 'published', 'slug' => Str::slug($attributes['title']).'-'.uniqid()]);
    $this->bafi = $make(['title' => 'Καταφύγιο Μπάφι', 'mountain' => 'Πάρνηθα', 'location' => 'Μπάφι', 'elevation_m' => 1160]);
    $this->tsakos = $make(['title' => 'Καταφύγιο Ε. Τσάκος', 'mountain' => 'Κιθαιρώνας', 'location' => 'Πέταλο', 'elevation_m' => 1090]);
    $this->chatzidis = $make(['title' => 'Καταφύγιο Δ. Χατζίδης', 'mountain' => 'Ζήρια', 'location' => 'Οροπέδιο', 'elevation_m' => 1540]);
    // Name matches a shelter, but no mountain data and a 50 m elevation gap: only a suggestion
    $this->papathanasiou = $make(['title' => 'Καταφύγιο Α. Παπαθανασίου', 'mountain' => 'Γκιώνα', 'location' => 'Κεφαλάρι', 'elevation_m' => 1450]);
    $this->nothing = $make(['title' => 'Καταφύγιο Αετομηλίτσα', 'mountain' => 'Γράμος', 'location' => 'Αετομηλίτσα', 'elevation_m' => 1400]);
    // Editor-entered coordinates must never change, even with a perfect OSM match
    $this->manual = $make(['title' => 'Καταφύγιο ΕΟΣ Αγρινίου', 'mountain' => 'Παναιτωλικό', 'elevation_m' => 1154,
        'latitude' => 38.7, 'longitude' => 21.45, 'coordinates_source' => 'manual', 'coordinates_reviewed_at' => now()]);
});

it('auto-accepts confident matches, suggests the rest and keeps manual coordinates', function () {
    $this->artisan('altaroam:osm-refuges')->assertSuccessful();

    $bafi = $this->bafi->fresh();
    expect((float) $bafi->latitude)->toBe(38.17825)
        ->and((float) $bafi->longitude)->toBe(23.71543)
        ->and($bafi->osm_type)->toBe('node')
        ->and($bafi->osm_id)->toBe(2010101010)
        ->and($bafi->coordinates_source)->toBe('osm')
        ->and($bafi->osm_match_score)->toBeGreaterThanOrEqual(90)
        ->and($bafi->coordinates_reviewed_at)->toBeNull();

    // Greek "Ε. Τσάκος" ↔ OSM "Βαγγέλης Τσάκος"; Latin "Chatzidi Refuge" (a way, centre coordinates)
    expect($this->tsakos->fresh()->osm_id)->toBe(1228309003)
        ->and($this->chatzidis->fresh()->osm_type)->toBe('way')
        ->and((float) $this->chatzidis->fresh()->latitude)->toBe(37.946);

    $suggested = $this->papathanasiou->fresh();
    $candidates = json_decode($suggested->osm_candidates, true);
    expect($suggested->latitude)->toBeNull()
        ->and($candidates[0]['osm_id'])->toBe(4040404040)
        ->and($candidates[0]['score'])->toBeLessThan(75);

    expect($this->nothing->fresh()->latitude)->toBeNull()
        ->and($this->nothing->fresh()->osm_candidates)->toBeNull();

    $manual = $this->manual->fresh();
    expect((float) $manual->latitude)->toBe(38.7)->and($manual->osm_id)->toBeNull()->and($manual->coordinates_source)->toBe('manual');

    $run = OsmRun::latest('id')->first();
    expect($run->status)->toBe('success')
        ->and($run->stats)->toMatchArray(['auto' => 3, 'suggested' => 1, 'unmatched' => 1, 'manual_kept' => 1]);
});

it('is idempotent and writes nothing on a dry run', function () {
    $this->artisan('altaroam:osm-refuges --dry-run')->assertSuccessful();
    expect(Refuge::whereNotNull('osm_id')->count())->toBe(0);

    $this->artisan('altaroam:osm-refuges')->assertSuccessful();
    $before = Refuge::orderBy('id')->get()->map->only(['latitude', 'longitude', 'osm_id', 'osm_candidates', 'updated_at'])->all();

    $this->travel(5)->minutes();
    $this->artisan('altaroam:osm-refuges')->assertSuccessful();

    expect(Refuge::orderBy('id')->get()->map->only(['latitude', 'longitude', 'osm_id', 'osm_candidates', 'updated_at'])->all())->toEqual($before)
        ->and(OsmRun::latest('id')->first()->stats['changed'])->toBe(0);
});

it('lets editors review, accept, reject and enter coordinates manually', function () {
    $this->artisan('altaroam:osm-refuges')->assertSuccessful();
    $editor = User::factory()->create(['role' => 'editor']);
    $this->actingAs($editor);

    $this->get(route('admin.osm.refuges'))
        ->assertOk()
        ->assertSee('Καταφύγιο Α. Παπαθανασίου')
        ->assertSee('Καταφύγιο Παπαθανασίου')
        ->assertDontSee('Καταφύγιο Μπάφι');
    $this->get(route('admin.osm.refuges', ['filter' => 'auto']))->assertOk()->assertSee('Καταφύγιο Μπάφι');
    $this->get(route('admin.osm.refuges', ['filter' => 'unmatched']))->assertOk()->assertSee('Καταφύγιο Αετομηλίτσα');

    // reject the only suggestion → it does not come back on the next run
    $this->post(route('admin.osm.refuges.reject', $this->papathanasiou->id), ['candidate' => 'node/4040404040'])->assertRedirect();
    $this->artisan('altaroam:osm-refuges')->assertSuccessful();
    expect($this->papathanasiou->fresh()->osm_candidates)->toBeNull()
        ->and(json_decode($this->papathanasiou->fresh()->osm_rejected, true))->toBe(['node/4040404040']);

    // confirm an automatic match → reviewed, kept on later runs
    $this->post(route('admin.osm.refuges.accept', $this->bafi->id), ['candidate' => 'node/2010101010'])->assertRedirect();
    expect($this->bafi->fresh()->coordinates_reviewed_at)->not->toBeNull();

    // manual coordinates
    $this->post(route('admin.osm.refuges.manual', $this->nothing->id), ['latitude' => '40.1234567', 'longitude' => '20.98765'])->assertRedirect();
    $this->post(route('admin.osm.refuges.manual', $this->nothing->id), ['latitude' => '10', 'longitude' => '20'])->assertSessionHasErrors('latitude');
    $this->artisan('altaroam:osm-refuges')->assertSuccessful();
    $nothing = $this->nothing->fresh();
    expect($nothing->coordinates_source)->toBe('manual')->and((float) $nothing->latitude)->toBe(40.1234567);
    expect(OsmRun::latest('id')->first()->stats)->toMatchArray(['manual_kept' => 2, 'reviewed_kept' => 1]);
});

it('accepts a suggestion from the review screen', function () {
    $this->artisan('altaroam:osm-refuges')->assertSuccessful();
    $this->actingAs(User::factory()->create(['role' => 'admin']));

    $this->post(route('admin.osm.refuges.accept', $this->papathanasiou->id), ['candidate' => 'node/4040404040'])
        ->assertRedirect()->assertSessionHas('success');

    $refuge = $this->papathanasiou->fresh();
    expect((float) $refuge->latitude)->toBe(38.53)
        ->and($refuge->coordinates_source)->toBe('osm')
        ->and($refuge->coordinates_reviewed_at)->not->toBeNull()
        ->and($refuge->osm_candidates)->toBeNull();

    $this->post(route('admin.osm.refuges.accept', $this->nothing->id), ['candidate' => 'node/1'])->assertStatus(422);
});

it('forbids the review screen to members', function () {
    $this->actingAs(User::factory()->create(['role' => 'member']));
    $this->get(route('admin.osm.refuges'))->assertForbidden();
    $this->post(route('admin.osm.refuges.manual', $this->nothing->id), ['latitude' => 40, 'longitude' => 21])->assertForbidden();
});
