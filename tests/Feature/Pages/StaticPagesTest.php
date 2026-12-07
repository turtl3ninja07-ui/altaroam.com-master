<?php

use App\Models\Page;
use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
});

it('renders the about page in both locales', function () {
    $this->get('/about')->assertOk()
        ->assertSee('ar-wow', false)
        ->assertSee('Είμαστε άνθρωποι του βουνού.')
        ->assertSee('Όχι άλλο ένα<br>', false)
        ->assertDontSee('ar-stats', false);

    $this->get('/en/about')->assertOk()
        ->assertSee('We are mountain people.')
        ->assertSee('Respect for the mountains');
});

it('renders the contact page with the native form', function () {
    $this->get('/contact')->assertOk()
        ->assertSee('Ας μιλήσουμε')
        ->assertSee(route('contact.store'), false)
        ->assertSee('name="website"', false)
        ->assertSee('Αποστολή μηνύματος')
        ->assertDontSee('wpforms', false);

    $this->get('/en/contact')->assertOk()
        ->assertSee('Let’s talk')
        ->assertSee('Send message');
});

it('renders privacy and terms in both locales', function () {
    $this->get('/privacy-policy-2')->assertOk()
        ->assertSee('ΠΟΛΙΤΙΚΗ ΑΠΟΡΡΗΤΟΥ')
        ->assertSee('ΠΟΙΑ ΔΕΔΟΜΕΝΑ ΣΥΛΛΕΓΟΥΜΕ')
        ->assertSee('Τελευταία ενημέρωση: 30 Νοεμβρίου 2026')
        ->assertSee('SHARE MY HIKE')
        ->assertSee('www.dpa.gr')
        ->assertSee('Email: contact@altaroam.com')
        ->assertSee('13.'); // contact block numbered after the 11 cards
    $this->get('/en/privacy-policy')->assertOk()
        ->assertSee('PRIVACY POLICY')
        ->assertSee('WHAT DATA WE COLLECT')
        ->assertSee('under the CC BY 4.0 licence')
        ->assertDontSee(':licence');

    $this->get('/terms')->assertOk()
        ->assertSee('ΟΡΟΙ ΧΡΗΣΗΣ')
        ->assertSee('ΑΣΦΑΛΕΙΑ ΣΤΟ ΒΟΥΝΟ')
        ->assertSee('με άδεια CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/)')
        ->assertSee('ODbL 1.0')
        ->assertDontSee(':osm_licence');
    $this->get('/en/terms')->assertOk()
        ->assertSee('TERMS OF USE')
        ->assertSee('SAFETY IN THE MOUNTAINS')
        ->assertSee('call 112');
});

it('follows the configured open data licence and shows the operator when set', function () {
    config(['altaroam.open_data.content_licence.name' => 'CC BY-SA 4.0', 'altaroam.legal.operator' => 'AltaRoam, Athens']);

    $this->get('/en/terms')->assertOk()->assertSee('under the CC BY-SA 4.0 licence (https://creativecommons.org/licenses/by/4.0/)', false)
        ->assertSee('Data controller: AltaRoam, Athens');
});

it('renders the register page for guests and redirects members', function () {
    $this->get('/register')->assertOk()
        ->assertSee('ar-register-page', false)
        ->assertSee(route('register.store'), false)
        ->assertSee('name="password_confirmation"', false);
    $this->get('/en/register')->assertOk()->assertSee('Join us');

    $user = User::forceCreate(['username' => 'hiker', 'slug' => 'hiker', 'email' => 'hiker@example.com', 'password' => 'secret-pass', 'display_name' => 'Hiker', 'role' => 'member']);
    $this->actingAs($user)->get('/register')->assertRedirect(route('dashboard'));
});

it('shows the legal text edited in the admin instead of the default', function () {
    Page::forceCreate(['id' => 3218, 'title' => 'Όροι', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published',
        'body' => "<!-- wp:paragraph -->\n<p>Νέοι όροι χρήσης της πλατφόρμας.</p>\n<!-- /wp:paragraph -->"]);

    $this->get('/terms')->assertOk()->assertSee('Νέοι όροι χρήσης της πλατφόρμας.');
});

it('keeps the default legal text when the stored body is only block markup', function () {
    Page::forceCreate(['id' => 3218, 'title' => 'Όροι', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published',
        'body' => '<!-- wp:altaroam/terms-page /-->']);

    $this->get('/terms')->assertOk()->assertDontSee('ar-legal-custom');
});

it('renders error pages for missing storage files without a session', function () {
    // Laravel's /storage/{path} route runs outside the web middleware (no shared $errors)
    $status = $this->get('/storage/uploads/2026/05/does-not-exist.png')->status();

    expect($status)->toBeIn([403, 404]);
});

it('renders the 404 view outside the web middleware', function () {
    expect(view('errors.404')->render())->toContain('AltaRoam');
});
