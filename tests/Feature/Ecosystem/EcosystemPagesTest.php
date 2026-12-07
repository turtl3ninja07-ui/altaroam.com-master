<?php

use App\Http\Controllers\EcosystemController;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\OrganizationCategory;
use App\Models\OrganizationMember;
use App\Models\OrganizationType;
use App\Models\Route as Trail;
use App\Models\User;
use Illuminate\Support\Facades\Route;

function ecoUser(string $slug, array $attributes = []): User
{
    return User::forceCreate(array_merge([
        'username' => $slug, 'slug' => $slug, 'email' => "{$slug}@example.com",
        'password' => 'secret-password', 'display_name' => ucfirst($slug),
    ], $attributes));
}

beforeEach(function () {
    $this->withoutVite();

    // The join endpoint is wired by the lead in routes/web.php; register it here if it is not yet
    if (! Route::has('ecosystem.join')) {
        Route::post('ecosystem/{organization:slug}/join', [EcosystemController::class, 'join'])
            ->middleware('web')->name('ecosystem.join');
        Route::getRoutes()->refreshNameLookups();
    }

    $type = OrganizationType::create(['name' => 'Οργανισμός', 'slug' => 'organization']);
    $category = OrganizationCategory::create(['name' => 'Προστασία Φύσης', 'slug' => 'nature-conservation']);

    $this->callisto = Organization::create([
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published',
        'subtitle' => 'Περιβαλλοντική οργάνωση για την άγρια ζωή.', 'location' => 'Θεσσαλονίκη', 'since' => '2004',
        'partner_level' => 'Strategic Partner', 'website_url' => 'https://callisto.gr/', 'main_cta_url' => 'callisto.gr',
        'body' => '<p>Η «Καλλιστώ» είναι μη κερδοσκοπική οργάνωση.</p>', 'mission' => '<p>Προστασία της άγριας ζωής.</p>',
        'actions_count' => 90, 'areas_count' => 4,
        'gallery' => ['https://res.cloudinary.com/x/1.webp', 'https://res.cloudinary.com/x/2.webp'],
        'timeline' => [['year' => '2004', 'title' => 'Ίδρυση', 'text' => 'Ιδρύεται στη Θεσσαλονίκη.', 'url' => 'https://callisto.gr/']],
        'projects' => [['title' => 'LIFE Wild Wolf', 'type' => 'LIFE', 'status' => 'Active', 'text' => 'Προστασία του λύκου.']],
        'highlights' => [['icon' => 'bear', 'title' => 'Προστασία Αρκούδας', 'text' => 'Διατήρηση πληθυσμών']],
        'demo_token' => str_repeat('a', 32),
    ]);
    $this->callisto->types()->attach($type);
    $this->callisto->categories()->attach($category);

    $this->draft = Organization::create(['title' => 'Πρόχειρος φορέας', 'slug' => 'draft-org', 'status' => 'draft', 'demo_token' => str_repeat('b', 32)]);
    $this->demo = Organization::create(['title' => 'Demo φορέας', 'slug' => 'demo-org', 'status' => 'published', 'dashboard_status' => 'demo', 'demo_mode' => true, 'demo_token' => str_repeat('c', 32)]);

    $this->member = ecoUser('maria');
    $this->callisto->members()->attach($this->member, ['role' => 'volunteer', 'status' => 'approved', 'joined_at' => now()]);

    Trail::create(['title' => 'Μονοπάτι της Συνύπαρξης', 'slug' => 'monopati', 'status' => 'published', 'published_at' => now(), 'managed_by_organization_id' => $this->callisto->id, 'user_id' => $this->member->id]);
    Guide::create(['title' => 'Συνάντηση με αρκούδα', 'slug' => 'arkouda', 'status' => 'published', 'published_at' => now(), 'source_organization_id' => $this->callisto->id]);
});

it('lists only public profiles in the directory', function () {
    $this->get('/ecosystem')
        ->assertOk()
        ->assertSee('post-type-archive-alt_ecosystem', false)
        ->assertSee('Καλλιστώ')
        ->assertSee('data-type="organization"', false)
        ->assertSee('type-organization', false)
        ->assertSee('◎ 90 δράσεις')
        ->assertSee(route('ecosystem.show', 'callisto'), false)
        ->assertDontSee('Πρόχειρος φορέας')
        ->assertDontSee('Demo φορέας');
});

it('renders a full profile', function () {
    $this->get('/ecosystem/callisto')
        ->assertOk()
        ->assertSee('single-alt_ecosystem', false)
        ->assertSee('<span>Οργανισμός</span> · Προστασία Φύσης · AltaRoam EcoSystem', false)
        ->assertSee('href="https://callisto.gr" target="_blank"', false)
        ->assertSee('data-count="90"', false)
        ->assertSee('🐻')
        ->assertSee('Εθελοντές &amp; Μέλη', false)
        ->assertSee(route('passport', 'maria'), false)
        ->assertSee('1 διαδρομή')
        ->assertSee('Η «Καλλιστώ» είναι μη κερδοσκοπική οργάνωση.')
        ->assertSee('alt-eco-timeline-item', false)
        ->assertSee('alt-eco-gallery-item', false)
        ->assertSee('LIFE Wild Wolf')
        ->assertSee('Μονοπάτι της Συνύπαρξης')
        ->assertSee('Συνάντηση με αρκούδα')
        ->assertSee('Μαζί για τη φύση και την άγρια ζωή')
        ->assertDontSee('altaroam-demo-banner', false);
});

it('hides sections that are switched off', function () {
    $this->callisto->update(['show_gallery' => false, 'show_members' => false]);

    $this->get('/ecosystem/callisto')
        ->assertOk()
        ->assertDontSee('alt-eco-gallery-item', false)
        ->assertDontSee('eco-members', false)
        ->assertSee('no-members', false);
});

it('returns 404 for drafts and demos without a valid token', function () {
    $this->get('/ecosystem/draft-org')->assertNotFound();
    $this->get('/ecosystem/demo-org')->assertNotFound();
    $this->get('/ecosystem/draft-org?demo=wrong')->assertNotFound();
    $this->get('/ecosystem/demo-org?demo='.str_repeat('b', 32))->assertNotFound();
});

it('previews drafts and demos with the demo token', function () {
    $this->get('/ecosystem/draft-org?demo='.str_repeat('b', 32))
        ->assertOk()
        ->assertSee('altaroam-demo-banner', false)
        ->assertSee('AltaRoam Demo Preview')
        ->assertSee('noindex', false);

    $this->get('/ecosystem/demo-org?demo='.str_repeat('c', 32))->assertOk()->assertSee('Demo φορέας');
});

it('lets profile managers preview without a token', function () {
    $owner = ecoUser('owner');
    $this->draft->members()->attach($owner, ['role' => 'owner', 'status' => 'approved']);

    $this->actingAs($owner)->get('/ecosystem/draft-org')->assertOk()->assertSee('AltaRoam Demo Preview');
});

it('serves the English profile', function () {
    $this->callisto->setTranslation('en', 'subtitle', 'Environmental organisation for wildlife.');

    $this->get('/en/ecosystem')->assertOk()->assertSee('Organisations, Clubs &amp; Communities', false);
    $this->get('/en/ecosystem/callisto')
        ->assertOk()
        ->assertSee('<span>Organisation</span> · Nature Conservation', false)
        ->assertSee('Environmental organisation for wildlife.')
        ->assertSee('Volunteers &amp; Members', false);
});

it('stores a pending membership when a logged-in user joins', function () {
    $user = ecoUser('nikos');

    $this->actingAs($user)->get('/ecosystem/callisto')->assertOk()->assertSee('Γίνε μέλος')->assertSee('alt-eco-join-modal', false);

    $this->actingAs($user)
        ->postJson(route('ecosystem.join', 'callisto'), ['role' => 'volunteer'])
        ->assertOk()
        ->assertJson(['ok' => true, 'status' => 'pending']);

    $row = OrganizationMember::where('organization_id', $this->callisto->id)->where('user_id', $user->id)->first();
    expect($row->status)->toBe('pending')->and($row->role)->toBe('volunteer');

    // Pending members are not listed publicly and a second request does not duplicate the row
    $this->actingAs($user)->postJson(route('ecosystem.join', 'callisto'))->assertJson(['status' => 'pending']);
    expect(OrganizationMember::where('user_id', $user->id)->count())->toBe(1);
    $this->actingAs($user)->get('/ecosystem/callisto')->assertSee('Αίτημα σε αναμονή')->assertDontSee(route('passport', 'nikos'), false);
});

it('asks guests to log in instead of joining', function () {
    $this->postJson(route('ecosystem.join', 'callisto'))->assertUnauthorized()->assertJson(['login' => true]);
    expect(OrganizationMember::where('organization_id', $this->callisto->id)->count())->toBe(1);

    $this->get('/ecosystem/callisto')->assertSee("\$store.auth.open('login')", false);
});

it('refuses join requests for non-public profiles', function () {
    $this->actingAs(ecoUser('eleni'))->postJson(route('ecosystem.join', 'draft-org'))->assertNotFound();
});
