<?php

use App\Http\Controllers\App\Content\ActionController;
use App\Http\Controllers\App\Content\CollectionController;
use App\Http\Controllers\App\Content\GuideController;
use App\Http\Controllers\App\Content\HomeController;
use App\Http\Controllers\App\Content\OrganizationController;
use App\Http\Controllers\App\Content\PageController;
use App\Http\Controllers\App\Content\RegionController;
use App\Http\Controllers\App\Content\RouteController;
use App\Http\Controllers\App\Content\SearchController;
use App\Http\Controllers\App\Planning\NearbyController;
use App\Http\Controllers\App\Planning\TripController;
use App\Http\Controllers\App\Safety\AlertController;
use App\Http\Controllers\App\Safety\HikePlanController;
use App\Http\Controllers\App\Safety\WeatherController;
use Illuminate\Support\Facades\Route;

/* App API — content endpoints (included from routes/app_api.php, prefix api/app/v1, names app.v1.*). */

// ---- Home, search -------------------------------------------------------------
Route::get('home', HomeController::class)->name('home');
Route::get('search', SearchController::class)->name('search');

// ---- Routes (by id or slug) ------------------------------------------------------
Route::get('routes', [RouteController::class, 'index'])->name('routes.index');
Route::get('routes/{route}', [RouteController::class, 'show'])->name('routes.show');
Route::get('routes/{route}/map', [RouteController::class, 'map'])->name('routes.map');
Route::get('routes/{route}/gpx', [RouteController::class, 'gpx'])->name('routes.gpx');
Route::get('routes/{route}/weather', [WeatherController::class, 'route'])->middleware('throttle:60,1')->name('routes.weather');

// ---- Regions, collections ---------------------------------------------------------
Route::get('regions', [RegionController::class, 'index'])->name('regions.index');
Route::get('regions/{slug}', [RegionController::class, 'show'])->name('regions.show');
Route::get('regions/{slug}/map', [RegionController::class, 'map'])->name('regions.map');
Route::get('regions/{slug}/routes', [RegionController::class, 'routes'])->name('regions.routes');
Route::get('collections', [CollectionController::class, 'index'])->name('collections.index');
Route::get('collections/{slug}', [CollectionController::class, 'show'])->name('collections.show');
Route::get('collections/{slug}/routes', [CollectionController::class, 'routes'])->name('collections.routes');

// ---- Guides, actions, organisations, pages ----------------------------------------
Route::get('guides', [GuideController::class, 'index'])->name('guides.index');
Route::get('guides/{guide}', [GuideController::class, 'show'])->name('guides.show');
Route::get('actions', [ActionController::class, 'index'])->name('actions.index');
Route::get('actions/{action}', [ActionController::class, 'show'])->name('actions.show');
Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
Route::get('organizations/{organization}', [OrganizationController::class, 'show'])->name('organizations.show');
Route::get('pages/{page}', PageController::class)->whereIn('page', PageController::PAGES)->name('pages.show');

// ---- Safety: hazard alerts, weather, share my hike ------------------------------------
Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');
Route::get('alerts/{alert}', [AlertController::class, 'show'])->whereNumber('alert')->name('alerts.show');
Route::middleware('throttle:60,1')->group(function () {
    Route::get('weather', [WeatherController::class, 'point'])->name('weather');
    Route::get('refuges/{refuge}/weather', [WeatherController::class, 'refuge'])->name('refuges.weather');
});
Route::post('routes/{route}/hike-plans', [HikePlanController::class, 'store'])->middleware('throttle:10,10')->name('routes.hike-plans.store');
Route::get('hike-plans/{plan}', [HikePlanController::class, 'show'])->name('hike-plans.show');
Route::middleware('throttle:30,1')->group(function () {
    Route::post('hike-plans/{plan}/finish', [HikePlanController::class, 'finish'])->name('hike-plans.finish');
    Route::post('hike-plans/{plan}/extend', [HikePlanController::class, 'extend'])->name('hike-plans.extend');
});

// ---- Planning: trips, nearby --------------------------------------------------------
Route::get('trips/search', [TripController::class, 'search'])->name('trips.search');
Route::post('trips/preview', [TripController::class, 'preview'])->name('trips.preview');
Route::get('trips/{token}', [TripController::class, 'shared'])->name('trips.shared');
Route::get('trips/{token}/map', [TripController::class, 'map'])->name('trips.map');
Route::get('trips/{token}/gpx', [TripController::class, 'gpx'])->name('trips.gpx');
Route::get('nearby', NearbyController::class)->name('nearby');

// ---- Signed in ------------------------------------------------------------------------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('organizations/{organization}/join', [OrganizationController::class, 'join'])->middleware('throttle:20,1')->name('organizations.join');
    Route::get('me/organizations', [OrganizationController::class, 'mine'])->name('me.organizations');
    Route::get('me/hike-plans', [HikePlanController::class, 'mine'])->name('me.hike-plans');
    Route::get('me/trips', [TripController::class, 'index'])->name('me.trips.index');
    Route::post('me/trips', [TripController::class, 'store'])->name('me.trips.store');
    Route::get('me/trips/{token}', [TripController::class, 'show'])->name('me.trips.show');
    Route::put('me/trips/{token}', [TripController::class, 'update'])->name('me.trips.update');
    Route::delete('me/trips/{token}', [TripController::class, 'destroy'])->name('me.trips.destroy');
});
