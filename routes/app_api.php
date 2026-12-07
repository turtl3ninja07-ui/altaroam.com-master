<?php

use App\Http\Controllers\App\AuthController;
use Illuminate\Support\Facades\Route;

/*
 * App API for the AltaRoam mobile app: /api/app/v1, names app.v1.*
 * Bearer tokens (Sanctum), JSON only, ?lang=el|en. OpenAPI docs: /docs/api (Scramble).
 * Each area keeps its own block below; controllers live in app/Http/Controllers/App.
 */

// ---- Account ----------------------------------------------------------------
Route::middleware('throttle:app-auth')->group(function () {
    Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot');
});
Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::delete('me', [AuthController::class, 'destroy'])->name('me.destroy');
});

// ---- Areas (one file each) --------------------------------------------------
// community: profile, my routes, hike logs, ratings, saves, region follows, trail reports
require __DIR__.'/app_api/community.php';
// content: home, search, routes, regions, collections, guides, actions, organisations, pages, weather, alerts, share my hike, trips, nearby
require __DIR__.'/app_api/content.php';
// places: refuges + stay requests, events + sign-ups, partners, contact, newsletter
require __DIR__.'/app_api/places.php';
// notifications: devices, inbox, push preferences
require __DIR__.'/app_api/notifications.php';
