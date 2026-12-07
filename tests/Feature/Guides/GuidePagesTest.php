<?php

use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\NewsletterSubscriber;

beforeEach(function () {
    $this->withoutVite();

    $this->bear = Guide::create([
        'title' => 'Συνάντηση με αρκούδα', 'slug' => 'arkouda-sto-vouno', 'status' => 'published',
        'published_at' => '2026-07-22 19:14:28', 'category' => 'general', 'show_navigator' => true,
        'subtitle' => 'Πώς αντιδράς ψύχραιμα.',
        'source_enabled' => true, 'source_mode' => 'external',
        'source_external_name' => 'Καλλιστώ', 'source_external_url' => 'https://www.callisto.gr',
    ]);
    GuideSection::create(['guide_id' => $this->bear->id, 'position' => 1, 'title' => 'Γνωρίζοντας την αρκούδα', 'content' => '<p>Κείμενο ενότητας.</p>', 'box_type' => 'tip', 'box_content' => 'Μείνε ψύχραιμος.']);
    GuideSection::create(['guide_id' => $this->bear->id, 'position' => 2, 'title' => 'Τι κάνουμε', 'content' => '<p>Οπισθοχωρούμε.</p>', 'box_type' => 'warning', 'box_content' => 'Μην τρέξεις.']);
    GuideSection::create(['guide_id' => $this->bear->id, 'position' => 3, 'title' => null, 'content' => null]);

    $this->kit = Guide::create([
        'title' => 'Κιτ Πρώτων Βοηθειών', 'slug' => 'kit', 'status' => 'published',
        'published_at' => '2026-05-07 17:10:35', 'category' => 'safety', 'subtitle' => 'Τι να έχεις μαζί σου.',
    ]);
    $this->draft = Guide::create(['title' => 'Πρόχειρος οδηγός', 'slug' => 'draft-guide', 'status' => 'draft', 'category' => 'safety']);
});

it('lists published guides', function () {
    $this->get('/tips')
        ->assertOk()
        ->assertSee('ALTA ROAM JOURNAL')
        ->assertSee('Όλα τα άρθρα')
        ->assertSee('Συνάντηση με αρκούδα')
        ->assertSee('Κιτ Πρώτων Βοηθειών')
        ->assertSee('22 Ιουλίου 2026')
        ->assertSee('<span class="alt-guide-badge">Γενικό</span>', false)
        ->assertSee('alt-guides-newsletter', false)
        ->assertDontSee('Πρόχειρος οδηγός');
});

it('filters guides by category', function () {
    $this->get('/tips?guide_category=safety')
        ->assertOk()
        ->assertSee('Κιτ Πρώτων Βοηθειών')
        ->assertDontSee('Συνάντηση με αρκούδα')
        ->assertDontSee('Πρόχειρος οδηγός');
});

it('searches guides including section text', function () {
    $this->get('/tips?guide_search='.urlencode('Οπισθοχωρούμε'))
        ->assertOk()
        ->assertSee('Συνάντηση με αρκούδα')
        ->assertDontSee('Κιτ Πρώτων Βοηθειών');

    $this->get('/tips?guide_search=zzzz')
        ->assertOk()
        ->assertSee('Δεν βρέθηκαν οδηγοί.');
});

it('renders the english archive', function () {
    $this->get('/en/tips?guide_category=safety')
        ->assertOk()
        ->assertSee('All articles')
        ->assertSee('<span class="alt-guide-badge">Safety</span>', false)
        ->assertSee('Read more →');
});

it('renders a single guide with sections, boxes, toc, source and cta', function () {
    $this->get('/tips-guides/arkouda-sto-vouno')
        ->assertOk()
        ->assertSee('<h1>Συνάντηση με αρκούδα</h1>', false)
        ->assertSee('<span class="alt-guide-badge">Γενικό</span>', false)
        ->assertSee('id="guide-section-1"', false)
        ->assertSee('id="guide-section-2"', false)
        ->assertDontSee('id="guide-section-3"', false)
        ->assertSee('alt-guide-note-tip', false)
        ->assertSee('<strong>Προσοχή</strong>', false)
        ->assertSee('Περιεχόμενα')
        ->assertSee('href="#guide-section-2"', false)
        ->assertSee('Μοιράσου τον οδηγό')
        ->assertSee('ΠΡΟΕΛΕΥΣΗ ΠΕΡΙΕΧΟΜΕΝΟΥ')
        ->assertSee('από τον φορέα Καλλιστώ')
        ->assertSee('https://www.callisto.gr', false)
        ->assertSee('Σχετικά άρθρα')
        ->assertSee('Κιτ Πρώτων Βοηθειών')
        ->assertDontSee('Πρόχειρος οδηγός')
        ->assertSee('action="'.route('newsletter.store').'"', false)
        ->assertSee('<a href="'.route('routes.index').'">', false);
});

it('subscribes to the newsletter from the guide sidebar', function () {
    $this->from('/tips-guides/arkouda-sto-vouno')
        ->post(route('newsletter.store'), ['email' => 'hiker@example.com', 'source' => 'guide', '_form' => 'newsletter'])
        ->assertRedirect('/tips-guides/arkouda-sto-vouno');

    expect(NewsletterSubscriber::where('email', 'hiker@example.com')->exists())->toBeTrue();
});

it('returns 404 for unpublished or missing guides', function () {
    $this->get('/tips-guides/draft-guide')->assertNotFound();
    $this->get('/tips-guides/nope')->assertNotFound();
});

it('renders the english single guide with translations', function () {
    $this->bear->setTranslation('en', 'title', 'Meeting a bear');
    GuideSection::where('guide_id', $this->bear->id)->where('position', 1)->first()->setTranslation('en', 'title', 'Getting to know the bear');

    $this->get('/en/tips-guides/arkouda-sto-vouno')
        ->assertOk()
        ->assertSee('<h1>Meeting a bear</h1>', false)
        ->assertSee('Getting to know the bear')
        ->assertSee('<span class="alt-guide-badge">General</span>', false)
        ->assertSee('<strong>Warning</strong>', false)
        ->assertSee('CONTENT SOURCE')
        ->assertSee('<a href="'.lroute('routes.index', [], 'en').'">', false);
});
