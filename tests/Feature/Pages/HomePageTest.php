<?php

use App\Models\Action;
use App\Models\Page;
use App\Models\Refuge;
use App\Models\Route;

beforeEach(function () {
    $this->withoutVite();

    Route::create(['id' => 101, 'title' => 'Ζαγόρι Βίκος', 'slug' => 'zagori-vikos', 'status' => 'published',
        'distance_raw' => '12km', 'difficulty' => 'moderate', 'difficulty_raw' => 'Μεσαίο', 'published_at' => now()]);
    Route::create(['id' => 102, 'title' => 'Κρυφή πρόχειρη', 'slug' => 'kryfi', 'status' => 'draft']);
    Refuge::create(['title' => 'Καταφύγιο Καλέργη', 'slug' => 'kalergi', 'status' => 'published', 'mountain' => 'Λευκά Όρη', 'elevation_raw' => '1640']);
    Action::create(['id' => 201, 'title' => 'Καθαρισμός μονοπατιού', 'slug' => 'katharismos', 'status' => 'published',
        'subtitle' => 'Μαζί στο βουνό', 'date_label' => '17-19/07/2026', 'location' => 'Λευκά Όρη', 'published_at' => now()]);
});

it('renders the Greek homepage with legacy markup and data', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<title>ΑΡΧΙΚΗ - AltaRoam</title>', false)
        ->assertSee('home page page-id-2988', false)
        ->assertSee('ar-home-v2', false)
        ->assertSee('ΑΝΑΚΑΛΥΨΕ ΔΙΑΔΡΟΜΕΣ')
        ->assertSee('Λίγες αλλά ξεχωριστές διαδρομές')
        ->assertSee('Ζαγόρι Βίκος')
        ->assertSee('◎ 12km', false)
        ->assertSee('△ Μεσαίο', false)
        ->assertDontSee('Κρυφή πρόχειρη')
        ->assertSee('Καταφύγιο Καλέργη')
        ->assertSee('⌖ 1640', false)
        ->assertSee('Καθαρισμός μονοπατιού')
        ->assertSee('📅 17-19/07/2026', false)
        ->assertSee('Μαζί για τα ελληνικά βουνά')
        ->assertSee('We4All') // fallback partners when none are featured
        ->assertSee(route('newsletter.store'), false)
        ->assertSee("\$store.auth.open('login')", false)
        ->assertSee('altaroam-mobile-entry', false)
        ->assertSee('altaroam_mobile_entry_hidden_v2', false);
});

it('uses the editable copy stored on page 2988', function () {
    Page::forceCreate(['id' => 2988, 'title' => 'ΑΡΧΙΚΗ', 'slug' => 'home', 'locale' => 'el', 'status' => 'published',
        'blocks' => ['routes_title' => 'Οι αγαπημένες μας διαδρομές', 'hero_primary_label' => 'Πάμε βουνό']]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Οι αγαπημένες μας διαδρομές')
        ->assertSee('ΠΑΜΕ ΒΟΥΝΟ')
        ->assertDontSee('Λίγες αλλά ξεχωριστές διαδρομές');
});

it('renders a fully translated English homepage', function () {
    Page::forceCreate(['id' => 2988, 'title' => 'ΑΡΧΙΚΗ', 'slug' => 'home', 'locale' => 'el', 'status' => 'published',
        'blocks' => ['routes_title' => 'Ελληνικός τίτλος']]);

    $this->get('/en')
        ->assertOk()
        ->assertSee('<html lang="en-US"', false)
        ->assertSee('<title>Home - AltaRoam</title>', false)
        ->assertSee('DISCOVER ROUTES')
        ->assertSee('Few but remarkable routes')
        ->assertSee('Latest action from the community')
        ->assertSee('Together for the Greek mountains')
        ->assertSee('Stay connected with the community')
        ->assertSee('Take AltaRoam with you')
        ->assertSee('△ Moderate', false)
        ->assertSee(lroute('routes.show', 'zagori-vikos', 'en'), false)
        ->assertDontSee('Ελληνικός τίτλος')
        ->assertDontSee('Λίγες αλλά ξεχωριστές διαδρομές');
});

it('only shows the mobile entry overlay on the homepage', function () {
    $this->get('/about')->assertOk()->assertDontSee('altaroam-mobile-entry', false);
});

it('renders valid JSON-LD in the head', function () {
    $html = $this->get('/')->assertOk()->getContent();
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

    expect(json_decode($m[1] ?? '', true))->toHaveKey('@context', 'https://schema.org');
});
