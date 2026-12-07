<?php

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

beforeEach(function () {
    $this->withoutVite();
});

function secRoleUser(string $role, array $attributes = []): User
{
    return User::factory()->create(array_merge(['role' => $role], $attributes));
}

it('keeps every admin route behind the admin gate', function () {
    $paths = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'admin'))
        ->map(fn ($r) => $r->gatherMiddleware());

    expect($paths)->not->toBeEmpty();
    $paths->each(fn ($middleware) => expect($middleware)->toContain('auth')->toContain('can:admin'));

    $this->actingAs(secRoleUser('contributor'))->get('/admin')->assertForbidden();
    $this->actingAs(secRoleUser('member'))->get('/admin/users')->assertForbidden();
    auth()->logout();
    $this->get('/admin')->assertRedirect();
});

it('stops editors from managing staff accounts, staff roles or login emails', function () {
    $editor = secRoleUser('editor');
    $otherEditor = secRoleUser('editor');
    $admin = secRoleUser('admin');
    $member = secRoleUser('member', ['email' => 'member@example.com']);
    $this->actingAs($editor);

    // Other staff accounts are off limits (update + delete)
    $this->put(route('admin.users.update', $otherEditor->id), ['display_name' => 'X', 'role' => 'member'])->assertForbidden();
    $this->delete(route('admin.users.destroy', $otherEditor->id))->assertForbidden();
    $this->delete(route('admin.users.destroy', $admin->id))->assertForbidden();
    expect($otherEditor->fresh()->role)->toBe('editor')->and(User::find($admin->id))->not->toBeNull();

    // Promoting a member to editor/admin is admin-only
    $this->put(route('admin.users.update', $member->id), ['display_name' => 'M', 'role' => 'editor'])->assertSessionHasErrors('role');
    expect($member->fresh()->role)->toBe('member');

    // Email changes are ignored for editors (account takeover through password reset)
    $this->put(route('admin.users.update', $member->id), ['display_name' => 'M', 'email' => 'attacker@example.com', 'role' => 'contributor'])
        ->assertSessionHasNoErrors();
    expect($member->fresh())->email->toBe('member@example.com')->role->toBe('contributor');

    // Admins still can
    $this->actingAs($admin)->put(route('admin.users.update', $member->id), ['display_name' => 'M', 'email' => 'new@example.com', 'role' => 'editor'])
        ->assertSessionHasNoErrors();
    expect($member->fresh())->email->toBe('new@example.com')->role->toBe('editor');
});

it('does not let an organization admin demote the owner by re-adding them', function () {
    $org = Organization::create(['title' => 'Org', 'slug' => 'org', 'status' => 'published', 'dashboard_status' => 'published']);
    $owner = secRoleUser('member', ['username' => 'theowner']);
    $orgAdmin = secRoleUser('member');
    OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'status' => 'approved', 'joined_at' => now()]);
    OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $orgAdmin->id, 'role' => 'admin', 'status' => 'approved', 'joined_at' => now()]);

    $this->actingAs($orgAdmin)->post(route('ecosystem.dashboard.members.store', $org->id), ['identifier' => 'theowner', 'role' => 'member'])
        ->assertForbidden();
    expect(OrganizationMember::where('user_id', $owner->id)->value('role'))->toBe('owner');

    // …nor touch their own row that way
    $this->actingAs($orgAdmin)->post(route('ecosystem.dashboard.members.store', $org->id), ['identifier' => $orgAdmin->username, 'role' => 'member'])
        ->assertForbidden();
});

it('blocks IDOR on dashboard routes, autosave and draft map data', function () {
    $author = secRoleUser('contributor');
    $intruder = secRoleUser('contributor');
    $draft = Route::forceCreate(['title' => 'Draft', 'slug' => 'secret-draft', 'status' => 'draft', 'user_id' => $author->id]);

    $this->actingAs($intruder);
    $this->get(route('dashboard.routes.edit', $draft->id))->assertForbidden();
    $this->put(route('dashboard.routes.update', $draft->id), ['title' => 'Hacked'])->assertForbidden();
    $this->postJson(route('dashboard.routes.autosave'), ['route_id' => $draft->id, 'title' => 'Hacked'])->assertForbidden();
    $this->getJson('/routes/secret-draft/map.json')->assertNotFound();
    expect($draft->fresh()->title)->toBe('Draft');

    // The author gets the draft map, but never as a publicly cacheable response
    $this->actingAs($author)->getJson('/routes/secret-draft/map.json')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('keeps unpublished EcoSystem profiles private without the demo token', function () {
    $org = Organization::create(['title' => 'Hidden', 'slug' => 'hidden-org', 'status' => 'draft', 'dashboard_status' => 'demo', 'demo_mode' => true, 'demo_token' => str_repeat('k', 32)]);

    $this->get('/ecosystem/hidden-org')->assertNotFound();
    $this->get('/ecosystem/hidden-org?demo=wrong')->assertNotFound();
    $this->get('/ecosystem/hidden-org?demo='.str_repeat('k', 32))->assertOk()->assertSee('noindex', false);
    expect($org->exists)->toBeTrue();
});

it('requires CSRF tokens on state-changing web routes', function () {
    $exempt = ['notifications/unsubscribe/{user}', 'regions/unfollow/{user}/{region}'];
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($r) => array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) && in_array('web', $r->gatherMiddleware(), true))
        ->reject(fn ($r) => in_array($r->uri(), $exempt, true));

    expect($routes)->not->toBeEmpty();
    $routes->each(fn ($r) => expect($r->excludedMiddleware())->not->toContain(ValidateCsrfToken::class));
});
