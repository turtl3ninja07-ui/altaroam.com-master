<?php

use App\Mail\Notices\PartnerInquiryReceived;
use App\Models\LocalPartner;
use App\Models\LocalPartnerClick;
use App\Models\PartnerInquiry;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    config(['altaroam.contact_email' => 'team@altaroam.test']);

    $this->routeRegion = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $this->trail = Route::create(['title' => 'Φαράγγι Βίκου', 'slug' => 'vikos', 'status' => 'published']);
    $this->trail->regions()->attach($this->routeRegion->id);
    $this->refugeRegion = RefugeRegion::create(['name' => 'Κρήτη', 'slug' => 'krhth']);
    $this->refuge = Refuge::create(['title' => 'Καταφύγιο Καλέργη', 'slug' => 'kalergi', 'status' => 'published', 'refuge_region_id' => $this->refugeRegion->id]);

    $this->guide = LocalPartner::create([
        'name' => 'Zagori Guides', 'slug' => 'zagori-guides', 'category' => 'guide', 'status' => 'published',
        'tagline' => 'Πιστοποιημένοι οδηγοί στο Ζαγόρι', 'website' => 'https://zagori.example.com', 'phone' => '+30 26530 00000',
    ]);
    $this->guide->setTranslation('en', 'tagline', 'Certified guides in Zagori');
    $this->guide->routes()->attach($this->trail->id);

    $this->sponsor = LocalPartner::create([
        'name' => 'Papingo Guesthouse', 'slug' => 'papingo', 'category' => 'guesthouse', 'status' => 'published',
        'sponsored' => true, 'sponsored_from' => now()->subDay(), 'sponsored_until' => now()->addMonth(), 'email' => 'stay@papingo.example.com',
    ]);
    $this->sponsor->routeRegions()->attach($this->routeRegion->id);

    $this->taverna = LocalPartner::create(['name' => 'Ταβέρνα Σφακιά', 'slug' => 'sfakia', 'category' => 'tavern', 'status' => 'published']);
    $this->taverna->refugeRegions()->attach($this->refugeRegion->id);

    LocalPartner::create(['name' => 'Hidden Draft', 'slug' => 'hidden', 'category' => 'other', 'status' => 'draft'])->routes()->attach($this->trail->id);
});

it('shows local partners on the route page, sponsored first and labelled', function () {
    $html = $this->get('/routes/vikos')
        ->assertOk()
        ->assertSee('Τοπικοί συνεργάτες')
        ->assertSee('Zagori Guides')
        ->assertSee('Papingo Guesthouse')
        ->assertSee('Χορηγούμενο')
        ->assertSee(route('partners.visit', 'zagori-guides'), false)
        ->assertDontSee('Hidden Draft')
        ->getContent();

    expect(strpos($html, 'Papingo Guesthouse'))->toBeLessThan(strpos($html, 'Zagori Guides'));

    $this->get('/en/routes/vikos')->assertOk()->assertSee('Local partners')->assertSee('Sponsored')->assertSee('Certified guides in Zagori');
});

it('drops the sponsored label once the validity dates have passed', function () {
    $this->sponsor->update(['sponsored_until' => now()->subDay()]);

    $this->get('/routes/vikos')->assertOk()->assertSee('Papingo Guesthouse')->assertDontSee('Χορηγούμενο');
});

it('shows partners on refuge and region pages', function () {
    $this->get('/katafygia/kalergi')->assertOk()->assertSee('Ταβέρνα Σφακιά')->assertDontSee('Zagori Guides');
    $this->get('/katafigia?refuge_region=krhth')->assertOk()->assertSee('Ταβέρνα Σφακιά');
    $this->get('/diadromes?region=ipeiros')->assertOk()->assertSee('Papingo Guesthouse');
    $this->get('/katafigia')->assertOk()->assertDontSee('id="local-partners"', false);
});

it('renders the partners directory with filters', function () {
    $this->get('/partners')->assertOk()->assertSee('Zagori Guides')->assertSee('Papingo Guesthouse')->assertSee('Ταβέρνα Σφακιά')->assertDontSee('Hidden Draft');
    $this->get('/partners?category=guide')->assertOk()->assertSee('Zagori Guides')->assertDontSee('Papingo Guesthouse');
    $this->get('/partners?region=ipeiros')->assertOk()->assertSee('Zagori Guides')->assertSee('Papingo Guesthouse')->assertDontSee('Ταβέρνα Σφακιά');
    $this->get('/en/partners')->assertOk()->assertSee('Local partners')->assertSee('Mountain guides');
});

it('counts outbound clicks and redirects to the website', function () {
    $this->get('/partners/zagori-guides/visit')->assertRedirect('https://zagori.example.com');
    $this->get('/partners/zagori-guides/visit')->assertRedirect('https://zagori.example.com');
    $this->post('/partners/zagori-guides/click/phone')->assertNoContent();

    expect(LocalPartnerClick::where(['local_partner_id' => $this->guide->id, 'target' => 'website'])->value('clicks'))->toBe(2)
        ->and(LocalPartnerClick::where(['local_partner_id' => $this->guide->id, 'target' => 'phone'])->value('clicks'))->toBe(1);

    $this->get('/partners/zagori-guides/visit', ['User-Agent' => 'Googlebot/2.1'])->assertRedirect();
    expect(LocalPartnerClick::where(['local_partner_id' => $this->guide->id, 'target' => 'website'])->value('clicks'))->toBe(2);

    $this->get('/partners/sfakia/visit')->assertNotFound();
    $this->post('/partners/zagori-guides/click/email')->assertNotFound();
    $this->get('/partners/hidden/visit')->assertNotFound();
});

it('stores and emails "become a partner" inquiries', function () {
    $this->get('/partners/become')->assertOk()->assertSee('Γίνε τοπικός συνεργάτης');
    $this->get('/en/partners/become')->assertOk()->assertSee('Become a local partner');

    $this->post('/partners/become', [
        'business_name' => 'Mountain Taxi', 'contact_name' => 'Γιώργος', 'email' => 'taxi@example.com',
        'category' => 'transport', 'area' => 'Ζαγόρι', 'message' => 'Μεταφορές πεζοπόρων.', 'consent' => '1',
    ])->assertRedirect(route('partners.become').'#partner-form')->assertSessionHas('inquiry', 'sent');

    expect(PartnerInquiry::sole())->business_name->toBe('Mountain Taxi')->status->toBe('new');
    Mail::assertQueued(PartnerInquiryReceived::class, fn ($m) => $m->hasTo('team@altaroam.test') && $m->hasReplyTo('taxi@example.com'));

    $this->post('/partners/become', ['business_name' => 'X'])->assertSessionHasErrorsIn('inquiry', ['contact_name', 'email', 'consent']);
    $this->post('/partners/become', ['business_name' => 'Bot', 'website_url' => 'spam'])->assertSessionHas('inquiry', 'sent');
    expect(PartnerInquiry::count())->toBe(1);
});

it('manages partners, links and inquiries in admin with click stats', function () {
    $admin = User::factory()->role('admin')->create();
    LocalPartnerClick::create(['local_partner_id' => $this->guide->id, 'day' => now()->toDateString(), 'target' => 'website', 'clicks' => 7]);

    $this->actingAs($admin)->get('/admin/partners')->assertOk()->assertSee('Zagori Guides')->assertSee('7 / 7');
    $this->actingAs($admin)->get("/admin/partners/{$this->guide->id}")->assertOk()->assertSee('Εξερχόμενα κλικ')->assertSee('Φαράγγι Βίκου');

    $this->actingAs($admin)->post('/admin/partners', [
        'name' => 'Vikos Outdoor', 'status' => 'published', 'category' => 'outfitter', 'website' => 'https://vikos.example.com',
        'sponsored' => '1', 'sponsored_from' => now()->toDateString(), 'sponsored_until' => now()->addYear()->toDateString(),
        'refuge_ids' => [$this->refuge->id], 'route_region_ids' => [$this->routeRegion->id],
        'tr' => ['en' => ['tagline' => 'Gear rental']],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $created = LocalPartner::where('name', 'Vikos Outdoor')->sole();
    expect($created->slug)->toBe('vikos-outdoor')
        ->and($created->isSponsored())->toBeTrue()
        ->and($created->refuges->modelKeys())->toBe([$this->refuge->id])
        ->and($created->routeRegions->modelKeys())->toBe([$this->routeRegion->id])
        ->and($created->tr('tagline', 'en'))->toBe('Gear rental');

    $inquiry = PartnerInquiry::create(['business_name' => 'B&B', 'contact_name' => 'Ε', 'email' => 'bb@example.com', 'locale' => 'el']);
    $this->actingAs($admin)->get('/admin/partner-inquiries')->assertOk()->assertSee('B&amp;B', false);
    $this->actingAs($admin)->post("/admin/partner-inquiries/{$inquiry->id}/action/contacted")->assertRedirect();
    expect($inquiry->fresh()->status)->toBe('contacted');
});
