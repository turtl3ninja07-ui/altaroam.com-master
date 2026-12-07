<?php

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Route;
use App\Models\RouteTimelineEntry;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();

    $this->org = Organization::create(['title' => 'Σύλλογος Άνδρου', 'slug' => 'andros-club', 'status' => 'published', 'dashboard_status' => 'published']);
    $this->otherOrg = Organization::create(['title' => 'Άλλος φορέας', 'slug' => 'other-org', 'status' => 'published', 'dashboard_status' => 'published']);

    $this->manager = User::factory()->create(['role' => 'member']);
    $this->volunteer = User::factory()->create(['role' => 'member']);
    $this->outsider = User::factory()->create(['role' => 'member']);
    $this->otherManager = User::factory()->create(['role' => 'member']);
    OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $this->manager->id, 'role' => 'moderator', 'status' => 'approved', 'joined_at' => now()]);
    OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $this->volunteer->id, 'role' => 'volunteer', 'status' => 'approved', 'joined_at' => now()]);
    OrganizationMember::create(['organization_id' => $this->otherOrg->id, 'user_id' => $this->otherManager->id, 'role' => 'owner', 'status' => 'approved', 'joined_at' => now()]);

    $this->trail = Route::create([
        'title' => 'Andros Route', 'slug' => 'andros-route', 'status' => 'published', 'published_at' => now(),
        'managed_by_organization_id' => $this->org->id, 'trail_status' => 'open', 'trail_condition' => 'good', 'trail_marking' => 'good',
        'description' => 'Αρχική περιγραφή', 'source' => 'official',
    ]);
    $this->foreign = Route::create(['title' => 'Ξένη', 'slug' => 'xeni', 'status' => 'published', 'managed_by_organization_id' => $this->otherOrg->id]);
});

function stewardPayload(array $overrides = []): array
{
    return array_merge([
        'trail_status' => 'partially_open', 'trail_condition' => 'difficult', 'trail_marking' => 'maintenance',
        'trail_warning' => 'Κατολίσθηση μετά το 3ο χλμ.', 'last_inspection_at' => now()->subDays(2)->toDateString(),
        'last_maintenance_at' => '', 'next_inspection_at' => now()->addMonth()->toDateString(),
    ], $overrides);
}

it('shows the "Μονοπάτια μας" tab with the organization routes to managers', function () {
    $this->actingAs($this->manager)->get(route('ecosystem.dashboard.edit', $this->org->id))
        ->assertOk()
        ->assertSee('Μονοπάτια μας')
        ->assertSee('Andros Route')
        ->assertDontSee('Ξένη')
        ->assertSee(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]), false);
});

it('lets a manager update only the passport fields, logging timeline + changelog', function () {
    $this->actingAs($this->manager)
        ->put(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]), stewardPayload([
            // Not in the whitelist: must be ignored
            'status' => 'draft', 'title' => 'Hacked', 'description' => 'Hacked', 'source' => 'community',
            'managed_by_organization_id' => $this->otherOrg->id, 'last_verified_at' => '2020-01-01',
        ]))
        ->assertRedirect(route('ecosystem.dashboard.edit', $this->org->id).'#trails')
        ->assertSessionHas('status');

    $trail = $this->trail->fresh();
    expect($trail->trail_status)->toBe('partially_open')
        ->and($trail->trail_condition)->toBe('difficult')
        ->and($trail->trail_marking)->toBe('maintenance')
        ->and($trail->trail_warning)->toBe('Κατολίσθηση μετά το 3ο χλμ.')
        ->and($trail->last_inspection_at->toDateString())->toBe(now()->subDays(2)->toDateString())
        ->and($trail->next_inspection_at->toDateString())->toBe(now()->addMonth()->toDateString())
        ->and($trail->last_maintenance_at)->toBeNull()
        // untouched
        ->and($trail->status)->toBe('published')
        ->and($trail->title)->toBe('Andros Route')
        ->and($trail->description)->toBe('Αρχική περιγραφή')
        ->and($trail->source)->toBe('official')
        ->and($trail->managed_by_organization_id)->toBe($this->org->id)
        ->and($trail->last_verified_at)->toBeNull();

    $entry = RouteTimelineEntry::where('route_id', $trail->id)->sole();
    expect($entry->organization_id)->toBe($this->org->id)
        ->and($entry->date->toDateString())->toBe(now()->toDateString())
        ->and($entry->description)->toContain('Κατάσταση: Ανοιχτή → Μερικώς ανοιχτή');

    $log = $trail->meta['changelog'];
    expect($log)->toHaveCount(1)
        ->and($log[0]['by'])->toBe($this->manager->id)
        ->and($log[0]['organization_id'])->toBe($this->org->id)
        ->and($log[0]['changes']['trail_status'])->toEqual(['from' => 'open', 'to' => 'partially_open'])
        ->and(array_keys($log[0]['changes']))->not->toContain('last_maintenance_at');

    // The public passport shows the new status and the timeline entry
    $this->get('/routes/andros-route')->assertOk()->assertSee('Μερικώς ανοιχτή');

    // Saving the same values again adds nothing
    $this->actingAs($this->manager)->put(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]), stewardPayload())
        ->assertSessionHas('status', __('stewardship.no_changes'));
    expect(RouteTimelineEntry::where('route_id', $trail->id)->count())->toBe(1);
    Mail::assertNothingQueued();
});

it('validates the enum values and dates', function () {
    $this->actingAs($this->manager)
        ->put(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]), stewardPayload([
            'trail_status' => 'wide_open', 'trail_condition' => 'muddy', 'trail_marking' => 'painted', 'last_inspection_at' => 'yesterday',
        ]))
        ->assertRedirect()
        ->assertSessionHasErrorsIn('stewardship', ['trail_status', 'trail_condition', 'trail_marking', 'last_inspection_at']);

    $this->actingAs($this->manager)
        ->put(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]), stewardPayload(['last_inspection_at' => now()->addDay()->toDateString()]))
        ->assertSessionHasErrorsIn('stewardship', ['last_inspection_at']);

    expect($this->trail->fresh()->trail_status)->toBe('open');
});

it('forbids non-managers and members of other organizations', function () {
    $url = route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]);

    $this->actingAs($this->volunteer)->put($url, stewardPayload())->assertForbidden();
    $this->actingAs($this->outsider)->put($url, stewardPayload())->assertForbidden();
    $this->actingAs($this->otherManager)->put($url, stewardPayload())->assertForbidden();
    // A manager of another org cannot reach this route through their own org either
    $this->actingAs($this->otherManager)->put(route('ecosystem.dashboard.trails.update', [$this->otherOrg->id, $this->trail->id]), stewardPayload())->assertNotFound();
    // …nor can our manager touch a route the organization does not manage
    $this->actingAs($this->manager)->put(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->foreign->id]), stewardPayload())->assertNotFound();

    auth()->logout();
    $this->put($url, stewardPayload())->assertRedirect(route('home', ['login' => 1]));

    expect($this->trail->fresh()->trail_status)->toBe('open');
    expect(RouteTimelineEntry::count())->toBe(0);
});

it('lets platform editors steward any organization', function () {
    $editor = User::factory()->create(['role' => 'editor']);

    $this->actingAs($editor)->put(route('ecosystem.dashboard.trails.update', [$this->org->id, $this->trail->id]), stewardPayload(['trail_status' => 'closed']))
        ->assertRedirect();

    expect($this->trail->fresh()->trail_status)->toBe('closed');
});
