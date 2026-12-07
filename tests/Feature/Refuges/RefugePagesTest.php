<?php

use App\Models\Refuge;
use App\Models\RefugeRegion;

beforeEach(function () {
    $this->withoutVite();

    $this->macedonia = RefugeRegion::create(['name' => 'Μακεδονία', 'slug' => 'makedonia']);
    $this->crete = RefugeRegion::create(['name' => 'Κρήτη', 'slug' => 'krhth']);

    $this->tzeki = Refuge::create([
        'title' => 'Καταφύγιο Τζέκη', 'slug' => 'katafygio-tzeki', 'status' => 'published',
        'refuge_region_id' => $this->macedonia->id, 'mountain' => 'Χορτιάτης', 'location' => 'Τζέκη',
        'elevation_raw' => '1000', 'elevation_m' => 1000, 'beds_raw' => '45',
        'contact_info' => 'Σ.Ε.Ο. Θεσσαλονίκης τηλ. 2310-224710', 'notes' => 'Σε λειτουργία',
    ]);
    $this->kalergi = Refuge::create([
        'title' => 'Καταφύγιο Καλέργη', 'slug' => 'katafygio-kalergi', 'status' => 'published',
        'refuge_region_id' => $this->crete->id, 'mountain' => 'Λευκά Όρη', 'elevation_raw' => '1640',
    ]);
    $this->draft = Refuge::create([
        'title' => 'Πρόχειρο καταφύγιο', 'slug' => 'katafygio-draft', 'status' => 'draft',
        'refuge_region_id' => $this->macedonia->id,
    ]);
});

it('lists published refuges with region chips and counts', function () {
    $this->get('/katafigia')
        ->assertOk()
        ->assertSee('alt-refuges-page', false)
        ->assertSee('ΟΛΕΣ ΟΙ ΠΕΡΙΟΧΕΣ')
        ->assertSee('Επαληθευμένη Πηγή')
        ->assertSee('Βρέθηκαν <strong>2</strong> καταφύγια', false)
        ->assertSee('Καταφύγιο Τζέκη')
        ->assertSee('△ Χορτιάτης')
        ->assertSee('1000 μ.')
        ->assertSee('45 κρεβάτια')
        ->assertSee('?refuge_region=krhth', false)
        ->assertSee(route('refuges.show', 'katafygio-tzeki'), false)
        ->assertDontSee('Πρόχειρο καταφύγιο');
});

it('filters refuges by region', function () {
    $this->get('/katafigia?refuge_region=krhth')
        ->assertOk()
        ->assertSee('Καταφύγια<br>Κρήτη', false)
        ->assertSee('Βρέθηκαν <strong>1</strong> καταφύγια', false)
        ->assertSee('Καταφύγιο Καλέργη')
        ->assertDontSee('Καταφύγιο Τζέκη');
});

it('sorts by altitude by default, by name on request, and counts refuges per region', function () {
    Refuge::create(['title' => 'Καταφύγιο Άλφα', 'slug' => 'alfa', 'status' => 'published', 'refuge_region_id' => $this->crete->id, 'elevation_raw' => '2100', 'elevation_m' => 2100]);

    $this->get('/katafigia')
        ->assertOk()
        ->assertSeeInOrder(['Καταφύγιο Άλφα', 'Καταφύγιο Τζέκη', 'Καταφύγιο Καλέργη'])
        ->assertSee('Τα ψηλότερα καταφύγια')
        ->assertSee('Κρήτη <span class="alt-rf-count">2</span>', false)
        ->assertSee('?sort=name', false);

    $this->get('/katafigia?sort=name')
        ->assertOk()
        ->assertSeeInOrder(['Καταφύγιο Άλφα', 'Καταφύγιο Καλέργη', 'Καταφύγιο Τζέκη'])
        ->assertSee('?refuge_region=krhth&amp;sort=name', false);
});

it('shows the empty state for an unknown region', function () {
    $this->get('/katafigia?refuge_region=atlantis')
        ->assertOk()
        ->assertSee('alt-no-results', false)
        ->assertSee('Βρέθηκαν <strong>0</strong> καταφύγια', false);
});

it('paginates 24 refuges per page with refuge_page', function () {
    foreach (range(1, 25) as $i) {
        Refuge::create(['title' => "Extra {$i}", 'slug' => "extra-{$i}", 'status' => 'published', 'refuge_region_id' => $this->crete->id]);
    }

    $this->get('/katafigia')->assertOk()->assertSee('alt-pagination', false)->assertSee('refuge_page=2', false);
    $this->get('/katafigia?refuge_region=krhth&refuge_page=2')
        ->assertOk()
        ->assertSee('Βρέθηκαν <strong>26</strong> καταφύγια', false)
        ->assertSee('class="current"', false);
});

it('renders the english archive', function () {
    $this->get('/en/refuges')
        ->assertOk()
        ->assertSee('ALL REGIONS')
        ->assertSee('<strong>2</strong> refuges found', false)
        ->assertSee('45 beds');
});

it('shows a refuge detail page', function () {
    $this->get('/katafygia/katafygio-tzeki')
        ->assertOk()
        ->assertSee('<h1>Καταφύγιο Τζέκη</h1>', false)
        ->assertSee('Τηλέφωνο')
        ->assertSee('href="tel:2310224710"', false)
        ->assertSee('Σε λειτουργία')
        ->assertSee('?refuge_region=makedonia', false)
        ->assertSee('Άλλα καταφύγια στην περιοχή');
});

it('lists other refuges of the same region on the detail page', function () {
    Refuge::create(['title' => 'Καταφύγιο Ολύμπου', 'slug' => 'olympos', 'status' => 'published', 'refuge_region_id' => $this->macedonia->id]);

    $this->get('/katafygia/katafygio-tzeki')
        ->assertOk()
        ->assertSee('Καταφύγιο Ολύμπου')
        ->assertDontSee('Καταφύγιο Καλέργη')
        ->assertDontSee('Πρόχειρο καταφύγιο');
});

it('returns 404 for unpublished or missing refuges', function () {
    $this->get('/katafygia/katafygio-draft')->assertNotFound();
    $this->get('/katafygia/does-not-exist')->assertNotFound();
});

it('renders the english detail page with translations', function () {
    $this->tzeki->setTranslation('en', 'title', 'Tzeki Refuge');
    $this->macedonia->setTranslation('en', 'name', 'Macedonia');

    $this->get('/en/refuges/katafygio-tzeki')
        ->assertOk()
        ->assertSee('<h1>Tzeki Refuge</h1>', false)
        ->assertSee('Phone')
        ->assertSee('Macedonia')
        ->assertSee('/en/refuges?refuge_region=makedonia', false);
});
