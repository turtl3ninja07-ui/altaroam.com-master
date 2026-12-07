<?php

use App\Models\Action;
use App\Models\ActionGalleryImage;
use App\Models\Guide;
use App\Models\GuideSection;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    $this->bear = Guide::create([
        'title' => 'Συνάντηση με αρκούδα', 'slug' => 'arkouda', 'status' => 'published', 'published_at' => now()->subDay(),
        'category' => 'general', 'subtitle' => 'Πώς αντιδράς ψύχραιμα.', 'excerpt' => 'Τι κάνεις αν δεις αρκούδα.',
        'source_enabled' => true, 'source_mode' => 'external', 'source_external_name' => 'Καλλιστώ', 'source_external_url' => 'https://www.callisto.gr',
    ]);
    $this->bear->setTranslation('en', 'title', 'Meeting a bear');
    GuideSection::create(['guide_id' => $this->bear->id, 'position' => 1, 'title' => 'Γνωρίζοντας την αρκούδα', 'content' => '<p>Κείμενο ενότητας.</p>', 'box_type' => 'tip', 'box_content' => 'Μείνε ψύχραιμος.']);
    GuideSection::create(['guide_id' => $this->bear->id, 'position' => 2, 'title' => null, 'content' => null]);
    $this->kit = Guide::create(['title' => 'Κιτ Πρώτων Βοηθειών', 'slug' => 'kit', 'status' => 'published', 'published_at' => now(), 'category' => 'safety']);
    Guide::create(['title' => 'Πρόχειρος οδηγός', 'slug' => 'draft-guide', 'status' => 'draft', 'category' => 'safety']);

    $this->report = Action::create([
        'title' => 'Ορειβατική Συγκέντρωση', 'slug' => 'sygkentrosi', 'status' => 'published', 'published_at' => now()->subDay(),
        'type' => 'report', 'date_label' => '17-19/07/2026', 'location' => 'Λευκά Όρη', 'partner_name' => 'ΕΟΣ Χανίων',
        'intro' => "Πρώτη γραμμή.\n\nΝέα παράγραφος.<script>alert(1)</script>", 'cta_url' => 'https://altaroam.com/draseis/',
    ]);
    ActionGalleryImage::create(['action_id' => $this->report->id, 'url' => 'https://res.cloudinary.com/x/a.jpg', 'position' => 0]);
    $this->upcoming = Action::create(['title' => 'Workshop πρώτων βοηθειών', 'slug' => 'workshop', 'status' => 'published', 'published_at' => now(), 'type' => 'upcoming']);
    Action::create(['title' => 'Πρόχειρη δράση', 'slug' => 'draft-action', 'status' => 'draft', 'type' => 'report']);
});

it('lists guides by category and text', function () {
    $this->getJson(APP_API.'/guides')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.slug', 'kit');
    $this->getJson(APP_API.'/guides?category=general')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'arkouda');
    $this->getJson(APP_API.'/guides?q='.urlencode('ενότητας'))->assertOk()->assertJsonPath('data.0.slug', 'arkouda');
    $this->getJson(APP_API.'/guides?category=cooking')->assertUnprocessable();
});

it('shows a guide with its sections and source', function () {
    $this->getJson(APP_API.'/guides/arkouda?lang=en')->assertOk()
        ->assertJsonPath('data.title', 'Meeting a bear')
        ->assertJsonCount(1, 'data.sections')
        ->assertJsonPath('data.sections.0.content.html', '<p>Κείμενο ενότητας.</p>')
        ->assertJsonPath('data.sections.0.box.type', 'tip')
        ->assertJsonPath('data.source.name', 'Καλλιστώ')
        ->assertJsonPath('data.related.0.slug', 'kit');

    $this->getJson(APP_API.'/guides/'.$this->kit->id)->assertOk()->assertJsonPath('data.slug', 'kit');
    $this->getJson(APP_API.'/guides/draft-guide')->assertNotFound();
});

it('lists actions by type and the featured one', function () {
    $this->getJson(APP_API.'/actions')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(APP_API.'/actions?type=report')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.type', 'report');
    $this->getJson(APP_API.'/actions?featured=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'workshop');
    $this->getJson(APP_API.'/actions?type=nope')->assertUnprocessable();
});

it('shows an action with sanitized texts, gallery and a localized call to action', function () {
    $data = $this->getJson(APP_API.'/actions/sygkentrosi')->assertOk()
        ->assertJsonPath('data.facts.location', 'Λευκά Όρη')
        ->assertJsonPath('data.partner.name', 'ΕΟΣ Χανίων')
        ->assertJsonPath('data.gallery.0', 'https://res.cloudinary.com/x/a.jpg')
        ->json('data');

    expect($data['intro']['html'])->toContain('<p>Πρώτη γραμμή.</p>')->not->toContain('<script>')
        ->and($data['cta']['url'])->toBe(lroute('actions.index'));
    $this->getJson(APP_API.'/actions/draft-action')->assertNotFound();
});
