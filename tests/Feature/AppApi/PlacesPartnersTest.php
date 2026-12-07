<?php

use App\Mail\Notices\PartnerInquiryReceived;
use App\Models\LocalPartner;
use App\Models\LocalPartnerClick;
use App\Models\PartnerInquiry;
use App\Models\Route;
use App\Models\RouteRegion;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/AppApiHelpers.php';

beforeEach(function () {
    Mail::fake();
    config(['altaroam.contact_email' => 'team@altaroam.test']);

    $this->region = RouteRegion::create(['name' => 'Ήπειρος', 'slug' => 'ipeiros']);
    $this->trail = Route::create(['title' => 'Φαράγγι Βίκου', 'slug' => 'vikos', 'status' => 'published']);
    $this->trail->regions()->attach($this->region->id);

    $this->guide = LocalPartner::create([
        'name' => 'Zagori Guides', 'slug' => 'zagori-guides', 'category' => 'guide', 'status' => 'published',
        'tagline' => 'Πιστοποιημένοι οδηγοί', 'website' => 'https://zagori.example.com', 'phone' => '+30 26530 00000',
        'latitude' => 39.88, 'longitude' => 20.75,
    ]);
    $this->guide->setTranslation('en', 'tagline', 'Certified guides');
    $this->guide->routes()->attach($this->trail->id);

    $this->sponsor = LocalPartner::create([
        'name' => 'Papingo Guesthouse', 'slug' => 'papingo', 'category' => 'guesthouse', 'status' => 'published',
        'sponsored' => true, 'sponsored_from' => now()->subDay(), 'sponsored_until' => now()->addMonth(), 'email' => 'stay@papingo.example.com',
        'latitude' => 39.97, 'longitude' => 20.72,
    ]);
    $this->sponsor->routeRegions()->attach($this->region->id);

    $this->taverna = LocalPartner::create(['name' => 'Ταβέρνα Σφακιά', 'slug' => 'sfakia', 'category' => 'tavern', 'status' => 'published', 'latitude' => 35.2, 'longitude' => 24.1]);
    LocalPartner::create(['name' => 'Hidden Draft', 'slug' => 'hidden', 'category' => 'other', 'status' => 'draft']);
});

function inquiryBody(array $overrides = []): array
{
    return array_merge([
        'business_name' => 'Taxi Zagori', 'contact_name' => 'Γιώργος', 'email' => 'taxi@example.com',
        'category' => 'transport', 'area' => 'Ζαγόρι', 'message' => 'Θέλουμε να συνεργαστούμε.', 'consent' => true,
    ], $overrides);
}

it('lists partners sponsored first, with category, region and nearby filters', function () {
    $this->getJson(APP_API.'/partners?lang=en')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.slug', 'papingo')
        ->assertJsonPath('data.0.sponsored', true)
        ->assertJsonMissing(['slug' => 'hidden']);

    $this->getJson(APP_API.'/partners?category=guide&lang=en')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.tagline', 'Certified guides')->assertJsonPath('data.0.website', 'https://zagori.example.com');
    $this->getJson(APP_API.'/partners?region=ipeiros')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson(APP_API.'/partners?region=kriti')->assertOk()->assertJsonCount(0, 'data');

    // Nearby: sponsored first, then nearest; Crete is out of range
    $this->getJson(APP_API.'/partners?near=39.88,20.75&radius_km=30')->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('data.0.slug', 'papingo')->assertJsonPath('data.1.slug', 'zagori-guides')
        ->assertJsonPath('data.1.distance_km', 0);

    $this->getJson(APP_API.'/partners?category=bank')->assertUnprocessable()->assertJsonValidationErrors('category');
});

it('shows a partner by id or slug', function () {
    $this->getJson(APP_API.'/partners/papingo')->assertOk()
        ->assertJsonPath('data.name', 'Papingo Guesthouse')->assertJsonPath('data.email', 'stay@papingo.example.com')->assertJsonPath('data.regions.0.slug', 'ipeiros');
    $this->getJson(APP_API.'/partners/'.$this->guide->id)->assertOk()->assertJsonPath('data.slug', 'zagori-guides');
    $this->getJson(APP_API.'/partners/hidden')->assertNotFound();
});

it('counts clicks like the site and returns the link to open', function () {
    $this->postJson(APP_API.'/partners/zagori-guides/clicks', ['kind' => 'website'])->assertOk()->assertJsonPath('data.url', 'https://zagori.example.com');
    $this->postJson(APP_API.'/partners/zagori-guides/clicks', ['kind' => 'website'])->assertOk();
    $this->postJson(APP_API.'/partners/zagori-guides/clicks', ['kind' => 'phone'])->assertOk()->assertJsonPath('data.url', 'tel:+302653000000');
    $this->postJson(APP_API.'/partners/zagori-guides/clicks', ['kind' => 'email'])->assertNotFound();
    $this->postJson(APP_API.'/partners/zagori-guides/clicks', ['kind' => 'fax'])->assertUnprocessable()->assertJsonValidationErrors('kind');
    $this->postJson(APP_API.'/partners/zagori-guides/clicks', ['kind' => 'website'], ['User-Agent' => 'Googlebot/2.1'])->assertOk();

    expect(LocalPartnerClick::where('local_partner_id', $this->guide->id)->where('target', 'website')->value('clicks'))->toBe(2)
        ->and(LocalPartnerClick::where('local_partner_id', $this->guide->id)->where('target', 'phone')->value('clicks'))->toBe(1);
});

it('sends a become-a-partner inquiry with the site validation and email', function () {
    $this->postJson(APP_API.'/partners/inquiries', inquiryBody(['website' => 'not a url', 'consent' => false, 'category' => 'bank']))
        ->assertUnprocessable()->assertJsonValidationErrors(['website', 'consent', 'category']);

    $this->postJson(APP_API.'/partners/inquiries?lang=en', inquiryBody())->assertCreated()->assertJsonStructure(['data' => ['id'], 'message']);

    $inquiry = PartnerInquiry::sole();
    expect($inquiry->business_name)->toBe('Taxi Zagori')->and($inquiry->locale)->toBe('en')->and($inquiry->ip)->not->toBeNull();
    Mail::assertQueued(PartnerInquiryReceived::class, fn ($m) => $m->hasTo('team@altaroam.test'));

    // Honeypot
    $this->postJson(APP_API.'/partners/inquiries', inquiryBody(['website_url' => 'http://spam.example']))->assertStatus(202);
    expect(PartnerInquiry::count())->toBe(1);
});
