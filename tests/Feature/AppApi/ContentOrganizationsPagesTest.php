<?php

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\OrganizationType;
use App\Models\Page;
use App\Models\Route as Trail;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    $type = OrganizationType::create(['name' => 'Οργανισμός', 'slug' => 'organization']);
    $this->callisto = Organization::create([
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published',
        'subtitle' => 'Περιβαλλοντική οργάνωση.', 'location' => 'Θεσσαλονίκη', 'website_url' => 'https://callisto.gr/',
        'body' => '<p>Η «Καλλιστώ» είναι μη κερδοσκοπική οργάνωση.</p>', 'mission' => '<p>Προστασία της άγριας ζωής.</p>',
        'highlights' => [['icon' => 'bear', 'title' => 'Προστασία Αρκούδας', 'text' => 'Διατήρηση πληθυσμών']],
    ]);
    $this->callisto->types()->attach($type);
    Organization::create(['title' => 'Πρόχειρος φορέας', 'slug' => 'draft-org', 'status' => 'draft']);
    Organization::create(['title' => 'Demo φορέας', 'slug' => 'demo-org', 'status' => 'published', 'dashboard_status' => 'demo', 'demo_mode' => true]);
    Trail::create(['title' => 'Μονοπάτι', 'slug' => 'monopati', 'status' => 'published', 'published_at' => now(), 'managed_by_organization_id' => $this->callisto->id]);
});

it('lists public organisations and shows a profile', function () {
    $this->getJson(APP_API.'/organizations')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type.slug', 'organization');
    $this->getJson(APP_API.'/organizations?type=club')->assertOk()->assertJsonCount(0, 'data');

    $data = $this->getJson(APP_API.'/organizations/callisto')->assertOk()
        ->assertJsonPath('data.title', 'Καλλιστώ')
        ->assertJsonPath('data.can_join', true)
        ->assertJsonPath('data.connected.routes.items.0.title', 'Μονοπάτι')
        ->json('data');
    expect($data['body_html'])->toContain('μη κερδοσκοπική')->and($data)->not->toHaveKey('membership');

    $this->getJson(APP_API.'/organizations/draft-org')->assertNotFound();
    $this->getJson(APP_API.'/organizations/demo-org')->assertNotFound();
});

it('lets a member ask to join (pending, like the website) and lists my memberships', function () {
    [$user, $token] = appUser();

    $this->postJson(APP_API.'/organizations/callisto/join', ['role' => 'volunteer'])->assertUnauthorized();
    $this->getJson(APP_API.'/me/organizations')->assertUnauthorized();
    $this->withToken($token)->postJson(APP_API.'/organizations/callisto/join', ['role' => 'chief'])->assertUnprocessable();
    $this->withToken($token)->postJson(APP_API.'/organizations/callisto/join', ['role' => 'volunteer'])->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.role', 'volunteer');
    $this->withToken($token)->postJson(APP_API.'/organizations/callisto/join')->assertOk()->assertJsonPath('data.status', 'pending');
    $this->withToken($token)->postJson(APP_API.'/organizations/demo-org/join')->assertNotFound();

    expect(OrganizationMember::where('user_id', $user->id)->count())->toBe(1);

    $this->withToken($token)->getJson(APP_API.'/organizations/callisto')->assertOk()->assertJsonPath('data.membership.status', 'pending');
    $this->withToken($token)->getJson(APP_API.'/me/organizations')->assertOk()
        ->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.organization.slug', 'callisto');
});

it('returns the legal pages with the licence filled in, and the about page', function () {
    config(['altaroam.open_data.content_licence.name' => 'CC BY-SA 4.0']);

    $terms = $this->getJson(APP_API.'/pages/terms?lang=en')->assertOk()
        ->assertJsonPath('data.format', 'structured')
        ->assertJsonPath('data.page', 'terms')
        ->json('data');
    expect(json_encode($terms['content'], JSON_UNESCAPED_UNICODE))->toContain('CC BY-SA 4.0')->not->toContain(':licence');

    $this->getJson(APP_API.'/pages/privacy?lang=el')->assertOk()->assertJsonPath('data.title', __('legal.privacy.meta_title', [], 'el'));
    $this->getJson(APP_API.'/pages/about?lang=en')->assertOk()->assertJsonPath('data.content.kicker', 'ABOUT ALTAROAM');
    $this->getJson(APP_API.'/pages/cookies')->assertNotFound();
});

it('returns an editor-written legal page as HTML', function () {
    Page::forceCreate(['id' => 3218, 'title' => 'Όροι', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published', 'body' => '<p>Νέοι όροι χρήσης.</p>']);

    $this->getJson(APP_API.'/pages/terms?lang=el')->assertOk()
        ->assertJsonPath('data.format', 'html')->assertJsonPath('data.html', '<p>Νέοι όροι χρήσης.</p>');
});

it('documents the content, safety and planning endpoints', function () {
    $this->get('/docs/api.json')->assertOk()
        ->assertJsonStructure(['paths' => ['/home', '/routes', '/routes/{route}', '/routes/{route}/map', '/alerts', '/hike-plans/{plan}', '/me/trips', '/nearby', '/pages/{page}']]);
});
