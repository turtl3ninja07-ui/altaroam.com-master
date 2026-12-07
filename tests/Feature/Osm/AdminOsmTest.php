<?php

use App\Jobs\RunOsmTask;
use App\Models\OsmRun;
use App\Models\Refuge;
use App\Models\User;
use App\Services\Osm\OsmPipeline;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Fixtures\osm\OsmFake;

beforeEach(function () {
    OsmFake::install();
    $this->withoutVite();
    $this->editor = User::factory()->create(['role' => 'editor']);
});

it('shows every job with its last run', function () {
    OsmRun::create(['task' => 'refuges', 'status' => 'success', 'stats' => ['auto' => 31, 'suggested' => 12, 'per_route' => ['x' => 1]], 'started_at' => now()->subMinute(), 'finished_at' => now()]);

    $this->actingAs($this->editor)->get(route('admin.osm.index'))
        ->assertOk()
        ->assertSee('OpenStreetMap')
        ->assertSee('altaroam:osm-refuges')
        ->assertSee('altaroam:osm-water')
        ->assertSee('altaroam:osm-pois')
        ->assertSee('altaroam:osm-trails')
        ->assertSee('altaroam:osm-protected-areas')
        ->assertSee('auto')
        ->assertSee('31')
        ->assertSee('OpenStreetMap contributors');
});

it('queues jobs from the admin and refuses duplicates', function () {
    Queue::fake();
    $this->actingAs($this->editor);

    $this->post(route('admin.osm.run', 'trails'), ['dry_run' => 1, 'network' => ['lwn'], 'limit' => 3])
        ->assertRedirect(route('admin.osm.index'))->assertSessionHas('success');

    $run = OsmRun::latest('id')->first();
    expect($run->only(['task', 'status', 'triggered_by', 'user_id', 'dry_run']))
        ->toBe(['task' => 'trails', 'status' => 'queued', 'triggered_by' => 'admin', 'user_id' => $this->editor->id, 'dry_run' => true])
        ->and($run->options)->toMatchArray(['network' => ['lwn'], 'limit' => 3, 'dry_run' => true]);
    Queue::assertPushed(RunOsmTask::class, fn ($job) => $job->runId === $run->id);

    $this->post(route('admin.osm.run', 'trails'))->assertSessionHas('warning');
    expect(OsmRun::count())->toBe(1);

    $this->post(route('admin.osm.run', 'nope'))->assertNotFound();
    $this->post(route('admin.osm.run', 'trails'), ['network' => ['xyz']])->assertSessionHasErrors('network.0');
});

it('runs the queued job and records the result', function () {
    Refuge::create(['title' => 'Καταφύγιο Μπάφι', 'slug' => 'bafi', 'status' => 'published', 'mountain' => 'Πάρνηθα', 'elevation_m' => 1160]);
    $this->actingAs($this->editor)->post(route('admin.osm.run', 'refuges'))->assertRedirect(); // sync queue in tests

    $run = OsmRun::latest('id')->first();
    expect($run->status)->toBe('success')
        ->and($run->stats['auto'])->toBe(1)
        ->and($run->log)->toContain('Καταφύγιο Μπάφι')
        ->and(Refuge::first()->osm_id)->toBe(2010101010);

    $this->get(route('admin.osm.runs.show', $run))->assertOk()->assertSee('Καταφύγιο Μπάφι')->assertSee('altaroam:osm-refuges');
});

it('records failures when Overpass is down', function () {
    Sleep::fake();
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('busy', 504)]);
    config(['services.overpass.retries' => 1]);

    $run = app(OsmPipeline::class)->run('refuges');
    expect($run->status)->toBe('failed')->and($run->error)->toContain('HTTP 504');

    $this->artisan('altaroam:osm-refuges')->assertFailed();
});

it('keeps the admin page for editors only', function () {
    $this->actingAs(User::factory()->create(['role' => 'member']))->get(route('admin.osm.index'))->assertForbidden();
    $this->post(route('admin.osm.run', 'water'))->assertForbidden();
});
