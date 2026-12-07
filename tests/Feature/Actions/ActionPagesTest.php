<?php

use App\Models\Action;
use App\Models\ActionGalleryImage;

beforeEach(function () {
    $this->withoutVite();

    $this->report = Action::create([
        'title' => '84η Πανελλήνια Ορειβατική Συγκέντρωση', 'slug' => 'orivatiki-sigkentrosi', 'status' => 'published',
        'published_at' => now()->subDay(), 'type' => 'report', 'subtitle' => 'Τρεις ημέρες στο βουνό.',
        'date_label' => '17-19/07/2026', 'location' => 'Λευκά Όρη, Κρήτη', 'partner_name' => 'ΕΟΣ Χανίων',
        'intro' => "<h2>Η συγκέντρωση</h2>\nΠρώτη γραμμή.\nΔεύτερη γραμμή.\n\nΝέα παράγραφος.<script>alert(1)</script>",
        'cta_url' => 'https://altaroam.com/draseis/',
    ]);
    ActionGalleryImage::create(['action_id' => $this->report->id, 'url' => 'https://res.cloudinary.com/x/a.jpg', 'position' => 0]);

    $this->upcoming = Action::create([
        'title' => 'Workshop πρώτων βοηθειών', 'slug' => 'workshop', 'status' => 'published',
        'published_at' => now(), 'type' => 'upcoming', 'date_label' => '1/9/2026', 'location' => 'Θεσσαλονίκη',
    ]);
    $this->draft = Action::create(['title' => 'Πρόχειρη δράση', 'slug' => 'draft-action', 'status' => 'draft', 'type' => 'report']);
});

it('renders the actions archive with featured, upcoming and report buckets', function () {
    $this->get('/draseis')
        ->assertOk()
        ->assertSee('page-id-3101', false)
        ->assertSee('ar-da-featured', false)
        ->assertSee('FEATURED STORY')
        ->assertSee('Workshop πρώτων βοηθειών')
        ->assertSee('ar-da-report-row', false)
        ->assertSee('84η Πανελλήνια Ορειβατική Συγκέντρωση')
        ->assertSee('Διάβασε το report →')
        ->assertDontSee('Πρόχειρη δράση')
        ->assertDontSee('ar-da-empty', false);
});

it('shows the upcoming empty state and hides empty reports', function () {
    Action::query()->delete();

    $this->get('/draseis')
        ->assertOk()
        ->assertSee('Δεν υπάρχουν ακόμα επερχόμενες δράσεις.')
        ->assertDontSee('ar-da-report-row', false)
        ->assertDontSee('ar-da-featured', false);
});

it('renders a single report with wpautop content, gallery and partner', function () {
    $this->get('/draseis/orivatiki-sigkentrosi')
        ->assertOk()
        ->assertSee('single-draseis', false)
        ->assertSee('AFTER ACTION REPORT')
        ->assertSee('Η ΔΡΑΣΗ')
        ->assertSee('<p>Πρώτη γραμμή.<br />', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('ΣΤΙΓΜΙΟΤΥΠΑ')
        ->assertSee('https://res.cloudinary.com/x/a.jpg', false)
        ->assertSee('ΕΟΣ Χανίων')
        ->assertSee('ΗΜΕΡΟΜΗΝΙΑ')
        ->assertDontSee('ΣΥΜΜΕΤΟΧΕΣ')
        ->assertSee('href="'.route('actions.index').'" class="ar-action-btn"', false);
});

it('uses upcoming wording for upcoming actions', function () {
    $this->get('/draseis/workshop')
        ->assertOk()
        ->assertSee('UPCOMING ACTION')
        ->assertSee('Θέλεις να συμμετέχεις;');
});

it('returns 404 for draft actions', function () {
    $this->get('/draseis/draft-action')->assertNotFound();
    $this->get('/en/actions/draft-action')->assertNotFound();
});

it('serves the English pages with translated content', function () {
    $this->report->setTranslation('en', 'title', '84th Panhellenic Mountaineering Gathering');

    $this->get('/en/actions')
        ->assertOk()
        ->assertSee('Upcoming actions')
        ->assertSee('84th Panhellenic Mountaineering Gathering')
        ->assertSee(route('en.actions.show', 'orivatiki-sigkentrosi'), false);

    $this->get('/en/actions/orivatiki-sigkentrosi')
        ->assertOk()
        ->assertSee('84th Panhellenic Mountaineering Gathering')
        ->assertSee('THE ACTION')
        ->assertSee('See all actions');
});
