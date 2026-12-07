<?php

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\OrganizationType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function ecoDashUser(string $slug, array $attributes = []): User
{
    return User::forceCreate(array_merge([
        'username' => $slug, 'slug' => $slug, 'email' => "{$slug}@example.com",
        'password' => 'secret-password', 'display_name' => ucfirst($slug), 'role' => 'member',
    ], $attributes));
}

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');

    $this->org = Organization::create([
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published',
        'subtitle' => 'Άγρια ζωή',
        'achievements' => [['icon' => '🏆', 'title' => 'Βραβείο', 'description' => 'Παλιό κλειδί description']],
        'highlights' => [['icon' => '🐻', 'title' => 'Αρκούδα', 'text' => 'Κείμενο']],
    ]);
    $this->owner = ecoDashUser('owner');
    $this->editor = ecoDashUser('orgeditor');
    $this->outsider = ecoDashUser('outsider');
    $this->applicant = ecoDashUser('applicant');
    OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $this->owner->id, 'role' => 'owner', 'status' => 'approved', 'joined_at' => now()]);
    OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $this->editor->id, 'role' => 'editor', 'status' => 'approved', 'joined_at' => now()]);
    $this->pending = OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $this->applicant->id, 'role' => 'member', 'status' => 'pending', 'joined_at' => now()]);
});

function ecoPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'subtitle' => 'Νέος υπότιτλος', 'action' => 'save',
        'show' => ['about' => 1, 'gallery' => 0], 'gallery_present' => 1,
    ], $overrides);
}

it('redirects guests and blocks non-members', function () {
    $this->get('/ecosystem-dashboard')->assertRedirect(route('home', ['login' => 1]));

    $this->actingAs($this->outsider)->get('/ecosystem-dashboard')->assertOk()->assertSee('Δεν έχεις πρόσβαση στο EcoSystem Dashboard.');
    $this->actingAs($this->outsider)->get("/ecosystem-dashboard/profiles/{$this->org->id}/edit")->assertForbidden();
    $this->actingAs($this->outsider)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload())->assertForbidden();
    expect($this->org->fresh()->subtitle)->toBe('Άγρια ζωή');
});

it('lists managed profiles and opens the editor', function () {
    $this->actingAs($this->owner)->get('/ecosystem-dashboard')->assertOk()->assertSee('Καλλιστώ');
    $this->actingAs($this->owner)->get("/ecosystem-dashboard/profiles/{$this->org->id}/edit")
        ->assertOk()->assertSee('Organization Workspace')->assertSee('Applicant')->assertSee('Παλιό κλειδί description');
    $this->actingAs($this->owner)->get("/ecosystem-dashboard?eco_edit={$this->org->id}")->assertRedirect(route('ecosystem.dashboard.edit', $this->org->id));
});

it('lets a manager edit the profile, blocks, watermark and translations, with a backup', function () {
    $this->actingAs($this->owner)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload([
        'body' => '<p>Σχετικά</p><script>alert(1)</script>',
        'website_url' => 'callisto.gr',
        'facebook_url' => 'javascript:alert(1)',
        'focus_keywords' => 'λύκος, αρκούδα , ',
        'blocks' => [
            'achievements' => json_encode([['icon' => '🏆', 'title' => 'Βραβείο', 'description' => 'Από description']]),
            'highlights' => '[]',
            'projects' => json_encode([['title' => 'LIFE', 'type' => 'LIFE', 'status' => 'Weird', 'text' => 'x', 'resources' => [['title' => 'Site', 'url' => 'example.org'], ['title' => 'bad', 'url' => '']]]]),
        ],
        'watermark_image' => UploadedFile::fake()->image('wm.png', 400, 200),
        'en' => ['title' => 'Callisto', 'subtitle' => 'Wildlife'],
    ]))->assertRedirect(route('ecosystem.dashboard.edit', $this->org->id))->assertSessionHasNoErrors();

    $org = $this->org->fresh();
    expect($org->subtitle)->toBe('Νέος υπότιτλος')
        ->and($org->body)->toContain('<p>Σχετικά</p>')->not->toContain('script')
        ->and($org->website_url)->toBe('https://callisto.gr')
        ->and($org->facebook_url)->toBeNull()
        ->and($org->focus_keywords)->toBe(['λύκος', 'αρκούδα'])
        ->and($org->achievements[0]['text'])->toBe('Από description')
        ->and($org->highlights)->toBe([])          // an empty list now clears the block
        ->and($org->projects[0]['status'])->toBe('Active')
        ->and($org->projects[0]['resources'])->toHaveCount(1)
        ->and($org->projects[0]['resources'][0]['url'])->toBe('https://example.org')
        ->and($org->watermark_media_id)->not->toBeNull()
        ->and($org->show_about)->toBeTrue()
        ->and($org->show_gallery)->toBeFalse()
        ->and($org->translationFor('en', 'title'))->toBe('Callisto')
        ->and($org->dashboard_status)->toBe('published');

    $backup = DB::table('organization_content_backups')->where('organization_id', $org->id)->first();
    expect($backup)->not->toBeNull()->and($backup->context)->toBe('dashboard:save')
        ->and(json_decode($backup->payload, true)['attributes']['subtitle'])->toBe('Άγρια ζωή');
});

it('changes the dashboard status with the action buttons', function () {
    $this->actingAs($this->owner)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload(['action' => 'draft']))->assertRedirect();
    expect($this->org->fresh())->dashboard_status->toBe('draft')->status->toBe('draft');

    $this->actingAs($this->owner)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload(['action' => 'hide']))->assertRedirect();
    expect($this->org->fresh())->dashboard_status->toBe('hidden')->status->toBe('published');

    // Owners cannot create demo links; platform staff can
    $this->actingAs($this->owner)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload(['action' => 'demo']))->assertRedirect();
    expect($this->org->fresh()->dashboard_status)->toBe('published');
    $admin = ecoDashUser('admin', ['role' => 'admin']);
    $this->actingAs($admin)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload(['action' => 'demo']))->assertRedirect();
    expect($this->org->fresh())->dashboard_status->toBe('demo')->demo_mode->toBeTrue()->demo_token->not->toBeNull();
});

it('lets org editors edit content but not status, slug or members', function () {
    $this->actingAs($this->editor)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload(['action' => 'hide', 'slug' => 'hijack']))->assertRedirect();
    $org = $this->org->fresh();
    expect($org->subtitle)->toBe('Νέος υπότιτλος')->and($org->dashboard_status)->toBe('published')->and($org->slug)->toBe('callisto');

    $this->actingAs($this->editor)->post("/ecosystem-dashboard/profiles/{$this->org->id}/members/{$this->pending->id}/approve")->assertForbidden();
    expect($this->pending->fresh()->status)->toBe('pending');
});

it('approves and rejects join requests', function () {
    $this->actingAs($this->owner)->post("/ecosystem-dashboard/profiles/{$this->org->id}/members/{$this->pending->id}/approve")->assertRedirect();
    expect($this->pending->fresh()->status)->toBe('approved');

    $other = ecoDashUser('other');
    $request = OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $other->id, 'role' => 'member', 'status' => 'pending']);
    $this->actingAs($this->owner)->post("/ecosystem-dashboard/profiles/{$this->org->id}/members/{$request->id}/reject")->assertRedirect();
    expect(OrganizationMember::find($request->id))->toBeNull();
});

it('approves a request created by the public join endpoint', function () {
    $joiner = ecoDashUser('joiner');
    $this->actingAs($joiner)->postJson(route('ecosystem.join', $this->org))->assertOk()->assertJsonPath('status', 'pending');
    $row = OrganizationMember::where('organization_id', $this->org->id)->where('user_id', $joiner->id)->firstOrFail();

    $this->actingAs($this->owner)->post(route('ecosystem.dashboard.members.approve', [$this->org->id, $row->id]))->assertRedirect();
    expect($row->fresh()->status)->toBe('approved')->and($this->org->isManagedBy($joiner))->toBeFalse();
});

it('guards member management', function () {
    $otherOrg = Organization::create(['title' => 'Άλλος', 'slug' => 'allos', 'status' => 'published']);
    $foreign = OrganizationMember::create(['organization_id' => $otherOrg->id, 'user_id' => $this->outsider->id, 'role' => 'member', 'status' => 'pending']);

    // A member row of another profile cannot be touched through this profile
    $this->actingAs($this->owner)->post("/ecosystem-dashboard/profiles/{$this->org->id}/members/{$foreign->id}/approve")->assertNotFound();

    // Admins (not owners) cannot hand out the owner role
    OrganizationMember::where('user_id', $this->editor->id)->update(['role' => 'admin']);
    $this->actingAs($this->editor)->patch("/ecosystem-dashboard/profiles/{$this->org->id}/members/{$this->pending->id}", ['role' => 'owner'])->assertSessionHasErrors('role');

    // Owners can add members by email
    $this->actingAs($this->owner)->post("/ecosystem-dashboard/profiles/{$this->org->id}/members", ['identifier' => 'outsider@example.com', 'role' => 'volunteer'])->assertRedirect();
    expect(OrganizationMember::where('organization_id', $this->org->id)->where('user_id', $this->outsider->id)->value('role'))->toBe('volunteer');
});

it('lets platform staff create a profile', function () {
    $type = OrganizationType::create(['name' => 'Σύλλογος', 'slug' => 'club']);
    $admin = ecoDashUser('boss', ['role' => 'admin']);

    $this->actingAs($this->owner)->get('/ecosystem-dashboard/profiles/new')->assertForbidden();
    $this->actingAs($admin)->get('/ecosystem-dashboard/profiles/new')->assertOk();
    $this->actingAs($admin)->post('/ecosystem-dashboard/profiles', ecoPayload(['title' => 'Ορειβατικός Σύλλογος', 'slug' => '', 'type_id' => $type->id, 'action' => 'draft']))->assertRedirect();

    $org = Organization::where('title', 'Ορειβατικός Σύλλογος')->firstOrFail();
    expect($org->slug)->toBe('oreivatikos-syllogos')->and($org->status)->toBe('draft')
        ->and($org->types()->pluck('slug')->all())->toBe(['club'])
        ->and($org->isManagedBy($admin))->toBeTrue();
});

it('uploads gallery images for a managed profile', function () {
    $json = $this->actingAs($this->owner)->postJson("/ecosystem-dashboard/profiles/{$this->org->id}/media", ['image' => UploadedFile::fake()->image('g.webp', 600, 400)])->assertOk()->json();
    $this->actingAs($this->outsider)->postJson("/ecosystem-dashboard/profiles/{$this->org->id}/media", ['image' => UploadedFile::fake()->image('g.jpg')])->assertForbidden();

    $this->actingAs($this->owner)->put("/ecosystem-dashboard/profiles/{$this->org->id}", ecoPayload(['gallery' => [$json['key'], 'https://res.cloudinary.com/x/1.webp']]))->assertRedirect();
    expect($this->org->fresh()->gallery)->toBe([$json['id'], 'https://res.cloudinary.com/x/1.webp']);
});
