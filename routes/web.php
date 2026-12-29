<?php

use App\Http\Controllers\ActionController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DevelopersController;
use App\Http\Controllers\Discovery\CollectionController;
use App\Http\Controllers\Discovery\NearbyController;
use App\Http\Controllers\Discovery\PlannerV2Controller;
use App\Http\Controllers\Discovery\RegionController;
use App\Http\Controllers\Discovery\TripController;
use App\Http\Controllers\EcosystemController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\GpxController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegacyController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\OfflineController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PassportController;
use App\Http\Controllers\RefugeController;
use App\Http\Controllers\Refuges\StayRequestController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\RouteMapController;
use App\Http\Controllers\Safety\HikePlanController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SiteGateController;
use App\Support\LegacyUrls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// GPX files uploaded per multi-day stage (dashboard)
Route::get('gpx/stages/{token}.gpx', [GpxController::class, 'stage'])->where('token', '[a-z0-9]{40}')->name('gpx.stage');
Route::get('gpx/stages/{token}/map.json', [GpxController::class, 'stageMap'])->where('token', '[a-z0-9]{40}')->middleware('throttle:120,1')->name('gpx.stage.map');

/*
| Public pages are registered once per locale. Greek (default) keeps the legacy
| WordPress paths; English lives under /en/ with English slugs. Route names are
| the same in both, with an "en." prefix for English: use lroute() in views.
*/
$paths = [
    'el' => ['routes' => 'diadromes', 'refuges' => 'katafigia', 'refuge' => 'katafygia', 'actions' => 'draseis', 'action' => 'draseis', 'privacy' => 'privacy-policy-2', 'regions' => 'perioxes', 'region' => 'route-region'],
    'en' => ['routes' => 'routes', 'refuges' => 'refuges', 'refuge' => 'refuges', 'actions' => 'actions', 'action' => 'actions', 'privacy' => 'privacy-policy', 'regions' => 'regions', 'region' => 'regions'],
];

// Pages renamed while on WordPress keep their old addresses
$renamed = fn (Request $request) => LegacyUrls::renamed($request);

foreach ($paths as $locale => $p) {
    Route::middleware("locale:{$locale}")
        ->prefix($locale === 'el' ? '' : $locale)
        ->name($locale === 'el' ? '' : "{$locale}.")
        ->group(function () use ($p, $renamed) {
            Route::get('/', HomeController::class)->name('home');
            Route::get('search', SearchController::class)->name('search');

            Route::get($p['routes'], [RouteController::class, 'index'])->name('routes.index');
            Route::get('routes/{trail:slug}', [RouteController::class, 'show'])->name('routes.show')->missing($renamed);

            Route::get($p['refuges'], [RefugeController::class, 'index'])->name('refuges.index');
            Route::get("{$p['refuge']}/{refuge:slug}", [RefugeController::class, 'show'])->name('refuges.show');

            Route::get('tips', [GuideController::class, 'index'])->name('guides.index');
            Route::get('tips-guides/{guide:slug}', [GuideController::class, 'show'])->name('guides.show')->missing($renamed);

            Route::get($p['actions'], [ActionController::class, 'index'])->name('actions.index');
            Route::get("{$p['action']}/{action:slug}", [ActionController::class, 'show'])->name('actions.show')->missing($renamed);

            Route::get('ecosystem', [EcosystemController::class, 'index'])->name('ecosystem.index');
            Route::get('ecosystem/{organization:slug}', [EcosystemController::class, 'show'])->name('ecosystem.show')->missing($renamed);

            Route::get('author/{user:slug}', PassportController::class)->name('passport')
                ->missing(fn (Request $request) => LegacyUrls::author($request));

            Route::get('about', [PageController::class, 'about'])->name('about');
            Route::get('contact', [ContactController::class, 'show'])->name('contact');
            Route::get($p['privacy'], [PageController::class, 'privacy'])->name('privacy');
            Route::get('terms', [PageController::class, 'terms'])->name('terms');
            Route::get('register', [AuthController::class, 'registerPage'])->name('register');

            // "Share my hike" (noindex): public share page + the creator's secret manage page; posts in routes/safety.php
            Route::get('hike/{plan}', [HikePlanController::class, 'show'])->name('hike.show');
            Route::get('hike/{plan}/manage/{secret}', [HikePlanController::class, 'manage'])->name('hike.manage');
            // Saved routes on this device (service worker / Cache Storage) and the open data + embed docs
            Route::get('offline', [OfflineController::class, 'page'])->name('offline');
            Route::get('developers', DevelopersController::class)->name('developers');
            // Discovery & planning: region landing pages, seasonal collections, nearby, trip planner
            Route::get($p['regions'], [RegionController::class, 'index'])->name('regions.index');
            Route::get("{$p['region']}/{region:slug}", [RegionController::class, 'show'])->name('regions.show');
            Route::get("{$p['region']}/{region:slug}/map.json", [RegionController::class, 'map'])->middleware('throttle:60,1')->name('regions.map');
            Route::get('collections', [CollectionController::class, 'index'])->name('collections.index');
            Route::get('collections/{slug}', [CollectionController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('collections.show');
            Route::get('nearby', [NearbyController::class, 'index'])->name('nearby');
            Route::get('nearby/data.json', [NearbyController::class, 'data'])->middleware('throttle:60,1')->name('nearby.data');
            // Trip planner (framed app and its JSON below, same URL for both locales); ?trip= opens a v1 trip in the v1 editor
            Route::get('trips/plan', [PlannerV2Controller::class, 'page'])->name('trips.plan');
            // Its user guide (Greek), opened from the planner's «Βοήθεια» tab and «?» links
            Route::get('trips/plan/help', [PlannerV2Controller::class, 'help'])->name('trips.plan_help');
            // Its address while it ran next to v1: shared links keep working
            Route::get('trips/plan-v2', [PlannerV2Controller::class, 'moved'])->name('trips.plan_v2');
            Route::get('trips/search.json', [TripController::class, 'search'])->middleware('throttle:120,1')->name('trips.search');
            Route::get('trips/draft/map.json', [TripController::class, 'draftMap'])->middleware('throttle:60,1')->name('trips.draft.map');
            Route::get('trips/draft/trip.gpx', [TripController::class, 'draftGpx'])->middleware('throttle:30,1')->name('trips.draft.gpx');
            Route::get('trips', [TripController::class, 'index'])->middleware('auth')->name('trips.index');
            Route::get('trips/{trip:share_token}', [TripController::class, 'show'])->where('trip', '[a-z0-9]{12,24}')->name('trips.show');
            Route::get('trips/{trip:share_token}/map.json', [TripController::class, 'map'])->where('trip', '[a-z0-9]{12,24}')->middleware('throttle:60,1')->name('trips.map');
            Route::get('trips/{trip:share_token}/trip.gpx', [TripController::class, 'gpx'])->where('trip', '[a-z0-9]{12,24}')->middleware('throttle:30,1')->name('trips.gpx');
            // Refuge stay requests, events calendar, local partners (POSTs too, so validation and emails follow the locale)
            Route::post("{$p['refuge']}/{refuge:slug}/stay-request", [StayRequestController::class, 'store'])->middleware('throttle:5,10')->name('refuges.stay-request');

            Route::get('events', [EventController::class, 'index'])->name('events.index');
            Route::get('events/{event:slug}', [EventController::class, 'show'])->name('events.show');
            Route::post('events/{event:slug}/register', [EventController::class, 'register'])->middleware('throttle:10,10')->name('events.register');
            Route::get('events/registration/{registration:token}', [EventController::class, 'registration'])->name('events.registration');
            Route::post('events/registration/{registration:token}/cancel', [EventController::class, 'cancel'])->middleware('throttle:10,1')->name('events.cancel');

            Route::get('partners', [PartnerController::class, 'index'])->name('partners.index');
            Route::get('partners/become', [PartnerController::class, 'become'])->name('partners.become');
            Route::post('partners/become', [PartnerController::class, 'inquire'])->middleware('throttle:5,10')->name('partners.inquiry');
        });
}

// Event calendar file and partner click tracking; same URL for both locales
Route::get('events/{event:slug}/calendar.ics', [EventController::class, 'ics'])->name('events.ics');
Route::get('partners/{partner:slug}/visit', [PartnerController::class, 'visit'])->middleware('throttle:60,1')->name('partners.visit');
Route::post('partners/{partner:slug}/click/{target}', [PartnerController::class, 'click'])->middleware('throttle:60,1')->name('partners.click');

// Route page map data (GeoJSON); same URL for both locales
Route::get('routes/{trail:slug}/map.json', RouteMapController::class)->middleware('throttle:120,1')->name('routes.map');
// "Save for offline": the URLs and map area to cache for a route (resources/js/site/offline.js)
Route::get('routes/{trail:slug}/offline.json', [OfflineController::class, 'manifest'])->middleware('throttle:30,1')->name('routes.offline');

Route::get('gate', [SiteGateController::class, 'show'])->name('gate.show');
Route::post('gate', [SiteGateController::class, 'unlock'])->middleware('throttle:10,1')->name('gate.unlock');

Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('contact.store');
Route::post('ecosystem/{organization:slug}/join', [EcosystemController::class, 'join'])->middleware('throttle:10,10')->name('ecosystem.join');
Route::post('newsletter', NewsletterController::class)->middleware('throttle:10,10')->name('newsletter.store');

// Trip planner v2: the framed app, its catalogue and shared plans (anyone may share; a link opens read-only)
Route::prefix('trips/plan-v2')->name('trips.plan_v2.')->group(function () {
    Route::get('app', [PlannerV2Controller::class, 'app'])->name('app');
    Route::get('api/trails', [PlannerV2Controller::class, 'trails'])->middleware('throttle:60,1')->name('trails');
    Route::get('api/regions', [PlannerV2Controller::class, 'regions'])->name('regions');
    Route::get('api/networks/{slug}/trails', [PlannerV2Controller::class, 'network'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('network');
    Route::get('api/osm/index', [PlannerV2Controller::class, 'osmIndex'])->middleware('throttle:60,1')->name('osm.index');
    Route::get('api/osm/lines', [PlannerV2Controller::class, 'osmLines'])->middleware('throttle:240,1')->name('osm.lines');
    Route::get('api/osm/pois', [PlannerV2Controller::class, 'osmPois'])->middleware('throttle:240,1')->name('osm.pois');
    Route::get('api/osm/trails/{osmId}', [PlannerV2Controller::class, 'osmTrail'])->whereNumber('osmId')->middleware('throttle:120,1')->name('osm.trail');
    Route::get('api/long/{slug}/trails', [PlannerV2Controller::class, 'longTrail'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('long');
    Route::post('api/shared-plans', [PlannerV2Controller::class, 'storeShared'])->middleware('throttle:20,1')->name('shared.store');
    Route::get('api/shared-plans/{code}', [PlannerV2Controller::class, 'showShared'])->where('code', '[a-z0-9]{8}')->middleware('throttle:60,1')->name('shared.show');
    // A member's plans («Τα ταξίδια μου»), synced with the browser by the planner
    Route::middleware('auth')->group(function () {
        Route::get('api/my-plans', [PlannerV2Controller::class, 'myPlans'])->middleware('throttle:60,1')->name('my.index');
        Route::put('api/my-plans/{clientId}', [PlannerV2Controller::class, 'saveMyPlan'])->where('clientId', '[A-Za-z0-9_-]{1,40}')->middleware('throttle:60,1')->name('my.save');
        Route::delete('api/my-plans/{clientId}', [PlannerV2Controller::class, 'destroyMyPlan'])->where('clientId', '[A-Za-z0-9_-]{1,40}')->middleware('throttle:60,1')->name('my.destroy');
    });
});

// Saved trips (members only; JSON from the planner)
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::post('trips', [TripController::class, 'store'])->name('trips.store');
    Route::put('trips/{trip:share_token}', [TripController::class, 'update'])->name('trips.update');
    Route::delete('trips/{trip:share_token}', [TripController::class, 'destroy'])->name('trips.destroy');
});

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');
Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,10')->name('register.store');
Route::post('logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('login', fn () => redirect()->route('home', ['login' => 1]))->name('login.page');

// Legacy WordPress URLs that no longer exist as pages
Route::get('katafygia', fn () => redirect()->route('refuges.index', status: 301));
Route::get('perifereia/{region}', [LegacyController::class, 'refugeRegion']);
Route::get('en/{any}', [LegacyController::class, 'englishFallback'])->where('any', '.*');
Route::fallback([LegacyController::class, 'fallback']);
