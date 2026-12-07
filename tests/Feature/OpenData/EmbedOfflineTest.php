<?php

use App\Http\Middleware\SiteGate;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteGpxFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    Storage::disk('uploads')->put('altaroam-gpx/e.gpx', '<?xml version="1.0"?><gpx version="1.1"><trk><trkseg>'
        .'<trkpt lat="39.0" lon="21.0"><ele>800</ele></trkpt><trkpt lat="39.01" lon="21.02"><ele>900</ele></trkpt><trkpt lat="39.02" lon="21.01"><ele>950</ele></trkpt>'
        .'</trkseg></trk></gpx>');
    Route::forceCreate(['id' => 7501, 'title' => 'Ενσωμάτωση', 'slug' => 'embed-route', 'status' => 'published', 'distance_km' => 8, 'difficulty' => 'easy']);
    RouteGpxFile::forceCreate(['route_id' => 7501, 'disk' => 'uploads', 'path' => 'altaroam-gpx/e.gpx']);
    Route::forceCreate(['id' => 7502, 'title' => 'Draft', 'slug' => 'embed-draft', 'status' => 'draft']);
    Refuge::forceCreate(['id' => 7601, 'title' => 'Καταφύγιο', 'slug' => 'embed-refuge', 'status' => 'published', 'latitude' => 38.1, 'longitude' => 22.2, 'elevation_m' => 1400]);
});

describe('embeds', function () {
    it('renders a frameable route widget for any origin', function () {
        $response = $this->get('/embed/routes/embed-route?lang=en&height=600&profile=0&theme=light')->assertOk()
            ->assertSee('Open on AltaRoam')
            ->assertSee('ar-embed--light', false)
            ->assertSee('map.json?lang=en', false)
            ->assertSee(url('en/routes/embed-route'), false)
            ->assertHeader('Content-Security-Policy', 'frame-ancestors *')
            ->assertHeaderMissing('X-Frame-Options');

        expect($response->headers->get('Content-Security-Policy-Report-Only'))->toContain('frame-ancestors *')
            ->and($response->headers->getCookies())->toBeEmpty()
            ->and($response->headers->get('Cache-Control'))->toContain('public');
    });

    it('serves the map data and a refuge widget', function () {
        $this->getJson('/embed/routes/embed-route/map.json')->assertOk()->assertJsonPath('type', 'FeatureCollection');
        $this->get('/embed/refuges/embed-refuge')->assertOk()->assertSee('Άνοιγμα στο AltaRoam')->assertSee('1.400 m');
    });

    it('404s for unpublished content', function () {
        $this->get('/embed/routes/embed-draft')->assertNotFound();
        $this->get('/embed/routes/embed-draft/map.json')->assertNotFound();
    });

    it('keeps X-Frame-Options on normal pages', function () {
        $this->get('/routes/embed-route')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    });

    it('bypasses the site gate when embeds are public', function () {
        config(['altaroam.gate.password' => 'secret', 'altaroam.embeds_public' => true]);
        $this->get('/embed/routes/embed-route')->assertOk();
        $this->get('/routes/embed-route')->assertRedirect(route('gate.show'));
    });

    it('stays gated when embeds are not public', function () {
        config(['altaroam.gate.password' => 'secret', 'altaroam.embeds_public' => false]);
        $this->get('/embed/routes/embed-route')->assertForbidden();
        $this->withCookie(SiteGate::COOKIE, SiteGate::token())->get('/embed/routes/embed-route')->assertOk();
    });

    it('offers the embed and offline buttons on published route pages only', function () {
        $this->get('/routes/embed-route')->assertOk()
            ->assertSee('arEmbed(', false)->assertSee('arOffline(', false)
            ->assertSee(__('offline.save', [], 'el'));
        $this->get('/en/routes/embed-route')->assertOk()->assertSee('Save for offline')->assertSee('Embed');
    });
});

describe('offline', function () {
    it('serves the service worker at the root scope without the gate', function () {
        config(['altaroam.gate.password' => 'secret']);
        $response = $this->get('/sw.js')->assertOk()
            ->assertHeader('Service-Worker-Allowed', '/')
            ->assertHeader('Content-Type', 'text/javascript; charset=UTF-8');

        expect($response->getContent())->toContain('const SW_VERSION =')->toContain('const CACHE_PREFIX = "ar-offline-v1:"')
            ->toContain("addEventListener('fetch'")
            // The PWA under /app/ has its own worker: never intercepted
            ->toContain('^\/(app|admin|dashboard|wp-json');
    });

    it('describes what to cache for a route', function () {
        $manifest = $this->getJson('/routes/embed-route/offline.json?locale=en')->assertOk()
            ->assertJsonPath('slug', 'embed-route')
            ->assertJsonPath('cache', 'ar-offline-v1:en:embed-route')
            ->assertJsonPath('page', url('en/routes/embed-route'))
            ->assertJsonPath('map', route('routes.map', 'embed-route'))
            ->assertJsonPath('tiles.max_tiles', config('altaroam.offline.max_tiles'))
            ->assertJsonStructure(['assets', 'images', 'gpx', 'tiles' => ['style', 'dem', 'min_zoom', 'max_zoom', 'dem_max_zoom']]);
        expect($manifest->json('bbox'))->toEqual([21, 39, 21.02, 39.02]);

        $this->getJson('/routes/embed-draft/offline.json')->assertNotFound();
    });

    it('has a "My offline routes" page in both languages', function () {
        $this->get('/offline')->assertOk()->assertSee('Οι offline διαδρομές μου')->assertSee('arOfflineList(', false)->assertSee('noindex', false);
        $this->get('/en/offline')->assertOk()->assertSee('My offline routes');
    });
});

describe('developers page', function () {
    it('documents the API and embeds in Greek and English', function () {
        $this->get('/developers')->assertOk()->assertSee('/api/v1/routes')->assertSee('ODbL')->assertSee('/embed/routes/embed-route', false);
        $this->get('/en/developers')->assertOk()->assertSee('Open data &amp; embeds', false)->assertSee('frame', false);
    });

    it('is listed in the sitemap and llms.txt', function () {
        expect($this->get('/sitemaps/pages.xml')->assertOk()->getContent())->toContain(url('developers'))->toContain(url('en/developers'));
        expect($this->get('/llms.txt')->assertOk()->getContent())->toContain(url('developers'))->toContain(url('api/v1'));
    });
});
