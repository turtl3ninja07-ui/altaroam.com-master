<?php

use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RouteRegion;
use App\Models\RouteStage;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();

    $this->author = User::create([
        'username' => 'stathis', 'slug' => 'stathis', 'email' => 'stathis@example.com',
        'password' => 'secret-password', 'display_name' => 'Στάθης', 'role' => 'member',
    ]);
    $this->region = RouteRegion::create(['name' => 'Πελοπόννησος', 'slug' => 'peloponnisos']);
    RouteRegion::create(['name' => 'Αττικη', 'slug' => 'attiki']);

    $this->platani = Route::create([
        'user_id' => $this->author->id, 'title' => 'Πλατάνι 1777μ', 'slug' => 'platani-1777m', 'status' => 'published',
        'published_at' => '2026-05-01 10:00:00', 'distance_raw' => '3.2', 'distance_km' => 3.2,
        'duration_raw' => '1:20', 'duration_minutes' => 80, 'elevation_raw' => '+302', 'difficulty' => 'easy',
        'overview' => 'Σύντομη ανάβαση.', 'description' => 'Ξεκινάμε από το χωριό.', 'tips' => '', 'wikiloc_id' => 907665,
    ]);
    $this->platani->regions()->attach($this->region);
    $this->platani->setTranslation('en', 'title', 'Platani 1777m');

    $this->andros = Route::create([
        'user_id' => $this->author->id, 'title' => 'Andros Route — 100 km', 'slug' => 'andros-route-100-km', 'status' => 'published',
        'published_at' => '2026-09-03 10:00:00', 'distance_raw' => '100', 'distance_km' => 100,
        'duration_raw' => '36:30 λεπτά–42', 'duration_minutes' => 2190, 'difficulty' => 'hard',
        'source' => 'certified', 'certification_type' => 'lqt', 'trail_status' => 'open', 'last_verified_at' => '2026-09-03',
        'format' => 'multi_day', 'total_days' => 10, 'data_quality' => ['official_gpx', 'certified'],
    ]);
    RouteStage::create(['route_id' => $this->andros->id, 'day' => 1, 'position' => 0, 'title' => 'Γαύριο → Βουρκωτή', 'start' => 'Γαύριο', 'finish' => 'Βουρκωτή', 'distance_km' => 12.5, 'ascent_m' => 640, 'difficulty' => 'moderate']);

    $this->draft = Route::create(['title' => 'Πρόχειρη διαδρομή', 'slug' => 'proxeiri-diadromi', 'status' => 'draft', 'user_id' => $this->author->id]);
});

it('lists published routes on the Greek and English archives', function () {
    $this->get('/diadromes')
        ->assertOk()
        ->assertSee('Όλες οι Διαδρομές')
        ->assertSee('Βρέθηκαν <strong>2</strong> διαδρομές', false)
        ->assertSee('Πλατάνι 1777μ')
        ->assertSee('Andros Route — 100 km')
        ->assertSee('Πελοπόννησος · 3.2 χλμ. · 1 ώρα 20 λεπτά · ▲ +302 μ.')
        ->assertSee('alt-rk-diff-easy', false)
        ->assertSee('Η εποχή δεν έχει δηλωθεί')
        ->assertSee('<option value="peloponnisos" >Πελοπόννησος</option>', false)
        ->assertDontSee('value="attiki"', false)
        ->assertSee('Leave No Trace')
        ->assertDontSee('Πρόχειρη διαδρομή')
        ->assertDontSee('alt-load-more-btn', false);

    $this->get('/en/routes')
        ->assertOk()
        ->assertSee('All Routes')
        ->assertSee('<strong>2</strong> routes found', false)
        ->assertSee('Platani 1777m')
        ->assertSee(url('/en/routes/platani-1777m'), false)
        ->assertDontSee('Πρόχειρη διαδρομή');
});

it('shows the best-season strip on archive cards', function () {
    $this->platani->update(['season' => 'Μάιο με Νοέμβριο']);

    $html = $this->get('/diadromes')->assertOk()
        ->assertSee('Εποχή: Μάιο με Νοέμβριο')
        ->assertSee('Καλύτερη εποχή: Μαΐ, Ιουν, Ιουλ, Αυγ, Σεπ, Οκτ, Νοε')
        ->getContent();

    // Platani has its 7 months on (Andros has no season)
    expect(substr_count($html, 'class="on'))->toBeGreaterThanOrEqual(7);
});

it('filters the archive', function () {
    $this->get('/diadromes?region=peloponnisos')->assertSee('Βρέθηκαν <strong>1</strong>', false)->assertSee('Πλατάνι');
    $this->get('/diadromes?difficulty='.rawurlencode('Δύσκολο'))->assertSee('Andros Route')->assertDontSee('Πλατάνι 1777μ');
    $this->get('/diadromes?difficulty=easy')->assertSee('Πλατάνι 1777μ')->assertDontSee('Andros Route');
    $this->get('/diadromes?distance=0-5')->assertSee('Βρέθηκαν <strong>1</strong>', false)->assertSee('Πλατάνι');
    $this->get('/diadromes?distance=10-999')->assertSee('Andros Route')->assertDontSee('Πλατάνι 1777μ');
    $this->get('/diadromes?duration=0-2')->assertSee('Πλατάνι 1777μ')->assertDontSee('Andros Route');
    $this->get('/diadromes?route_search=Andros')->assertSee('Βρέθηκαν <strong>1</strong>', false);
    $this->get('/diadromes?route_search=zzzz')->assertSee('Δεν βρέθηκαν διαδρομές με αυτά τα φίλτρα.');

    $this->get('/diadromes?sort=distance_asc')->assertSeeInOrder(['Πλατάνι 1777μ', 'Andros Route']);
    $this->get('/diadromes?sort=distance_desc')->assertSeeInOrder(['Andros Route', 'Πλατάνι 1777μ']);
});

it('loads more routes as an appendable partial', function () {
    foreach (range(1, 13) as $i) {
        Route::create(['title' => "Διαδρομή {$i}", 'slug' => "route-{$i}", 'status' => 'published', 'published_at' => now()->subDays($i)]);
    }

    $this->get('/diadromes')
        ->assertSee('Βρέθηκαν <strong>15</strong>', false)
        ->assertSee('Δες περισσότερες διαδρομές →')
        ->assertSee('alt-ajax-load-more', false);

    $response = $this->getJson('/diadromes?partial=1&page=2')->assertOk()
        ->assertJson(['found_posts' => 15, 'page' => 2, 'has_more' => false]);
    expect(substr_count($response->json('html'), 'class="alt-rk-card"'))->toBe(3);

    $this->getJson('/diadromes?partial=1&page=2&difficulty=hard')
        ->assertJson(['found_posts' => 1, 'has_more' => false]);
});

it('shows a community route with its sections', function () {
    $this->get('/routes/platani-1777m')
        ->assertOk()
        ->assertSee('<title>Πλατάνι 1777μ - AltaRoam</title>', false)
        ->assertSee('single-routes', false)
        ->assertSee('Διαδρομή της κοινότητας')
        ->assertSee('<strong>3.2 km</strong>', false)
        ->assertSee('<strong>Εύκολο</strong>', false)
        ->assertSee('href="#description"', false)
        ->assertDontSee('href="#tips"', false)
        ->assertDontSee('id="tips"', false)
        ->assertSee('embedv2.do?id=907665', false)
        ->assertSee(url('/author/stathis'), false)
        ->assertSee('WRITTEN BY');

    $this->get('/en/routes/platani-1777m')
        ->assertOk()
        ->assertSee('Platani 1777m')
        ->assertSee('Community route')
        ->assertSee('<strong>Easy</strong>', false);
});

it('shows the trail passport, partners and multi-day stages', function () {
    $org = Organization::create(['title' => 'Andros Routes', 'slug' => 'andros-routes', 'status' => 'published', 'body' => 'Μη κερδοσκοπικός φορέας που συντηρεί τα μονοπάτια της Άνδρου.']);
    $this->andros->update(['managed_by_organization_id' => $org->id]);

    $this->get('/routes/andros-route-100-km')
        ->assertOk()
        ->assertSee('ALTAROAM TRAIL PASSPORT')
        ->assertSee('Certified Route')
        ->assertSee('Leading Quality Trail')
        ->assertSee('Managed by Andros Routes')
        ->assertSee('ΚΥΡΙΟΣ ΔΙΑΧΕΙΡΙΣΤΗΣ')
        ->assertSee(url('/ecosystem/andros-routes'), false)
        ->assertSee('Επίσημο GPX')
        ->assertSee('<strong>10 ημέρες</strong>', false)
        ->assertSee('Τα στάδια της διαδρομής')
        ->assertSee('Γαύριο → Βουρκωτή')
        ->assertSee('12,5 km')
        ->assertSee('+640 m')
        ->assertSee('Μέτρια')
        ->assertSee('href="#stages"', false)
        ->assertDontSee('href="#map"', false);
});

it('hides unpublished routes', function () {
    $this->get('/routes/proxeiri-diadromi')->assertNotFound();
    $this->get('/en/routes/proxeiri-diadromi')->assertNotFound();
    $this->get('/routes/does-not-exist')->assertNotFound();
});

it('downloads GPX files through the legacy endpoints', function () {
    Storage::fake('uploads');
    $gpx = '<?xml version="1.0"?><gpx version="1.1" creator="test"><trk><name>Platani</name></trk></gpx>';
    Storage::disk('uploads')->put('altaroam-gpx/platani-1777m.gpx.txt', $gpx);
    RouteGpxFile::create(['route_id' => $this->platani->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/platani-1777m.gpx.txt', 'original_name' => 'platani-1777m.gpx']);

    $this->get('/routes/platani-1777m')->assertSee('/?ar_gpx_download=platani-1777m.gpx.txt', false)->assertSee('Κατέβασε GPX');

    $response = $this->get('/?ar_gpx_download=platani-1777m.gpx.txt')->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('application/gpx+xml')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('platani-1777m.gpx')->not->toContain('.txt')
        ->and($response->getContent())->toBe($gpx);

    $this->get('/?altaroam_download_gpx=platani-1777m.gpx.txt')->assertOk();
    $mobile = $this->get('/?altaroam_mobile_gpx='.$this->platani->id)->assertOk();
    expect($mobile->headers->get('Content-Disposition'))->toContain('platani-1777m.gpx');
});

it('serves GPX-storage references only when they match', function () {
    Storage::fake('uploads');
    $gpx = '<?xml version="1.0"?><gpx version="1.1" creator="test"></gpx>';
    $object = str_repeat('a', 64);
    $sha = hash('sha256', $gpx);
    $path = "altaroam-gpx/r2/routes/{$this->platani->id}/{$object}.gpx";
    Storage::disk('uploads')->put($path, $gpx);
    $query = "altaroam_gpx={$this->platani->id}&object={$object}&sha256={$sha}&bytes=".strlen($gpx);
    RouteGpxFile::create(['route_id' => $this->platani->id, 'disk' => 'uploads', 'path' => $path, 'legacy_url' => "https://altaroam.com/?{$query}"]);

    $this->get('/routes/platani-1777m')->assertSee('download=1', false);

    $ok = $this->get("/?{$query}&download=1")->assertOk();
    expect($ok->headers->get('Content-Type'))->toStartWith('application/gpx+xml')
        ->and($ok->headers->get('Content-Disposition'))->toContain("route-{$this->platani->id}.gpx");

    $this->get('/?altaroam_gpx='.$this->platani->id.'&object='.str_repeat('b', 64)."&sha256={$sha}&bytes=1")->assertNotFound();
});

it('rejects path traversal and GPX of unpublished routes', function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/secret.gpx.txt', '<gpx/>');
    RouteGpxFile::create(['route_id' => $this->draft->id, 'disk' => 'uploads', 'path' => 'altaroam-gpx/secret.gpx.txt']);

    $this->get('/?ar_gpx_download=../../.env')->assertStatus(400);
    $this->get('/?ar_gpx_download='.urlencode('..\\..\\secret.gpx.txt'))->assertStatus(400);
    $this->get('/?altaroam_download_gpx=.env')->assertStatus(400);
    $this->get('/?ar_gpx_download=missing.gpx.txt')->assertNotFound();
    $this->get('/?ar_gpx_download=secret.gpx.txt')->assertNotFound();
    $this->get('/?altaroam_mobile_gpx='.$this->draft->id)->assertNotFound();
});
