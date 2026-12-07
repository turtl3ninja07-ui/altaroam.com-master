<?php

use App\Http\Controllers\App\Places\ContactController;
use App\Http\Controllers\App\Places\EventController;
use App\Http\Controllers\App\Places\EventRegistrationController;
use App\Http\Controllers\App\Places\PartnerController;
use App\Http\Controllers\App\Places\RefugeController;
use App\Http\Controllers\App\Places\StayRequestController;
use Illuminate\Support\Facades\Route;

/* App API — places endpoints (included from routes/app_api.php, prefix api/app/v1, names app.v1.*). */
/* Form endpoints keep the web forms' throttles (same limits per IP / user). */

// ---- Refuges + stay requests ------------------------------------------------
Route::get('refuges', [RefugeController::class, 'index'])->name('refuges.index');
Route::get('refuge-regions', [RefugeController::class, 'regions'])->name('refuges.regions');
Route::get('refuges/{refuge}', [RefugeController::class, 'show'])->where('refuge', '[^/]+')->name('refuges.show');
Route::get('refuges/{refuge}/availability', [RefugeController::class, 'availability'])->where('refuge', '[^/]+')->name('refuges.availability');
Route::post('refuges/{refuge}/stay-requests', [StayRequestController::class, 'store'])->where('refuge', '[^/]+')->middleware('throttle:5,10')->name('refuges.stay-requests.store');

// ---- Events + sign-ups ------------------------------------------------------
Route::get('events', [EventController::class, 'index'])->name('events.index');
Route::get('events/{event}', [EventController::class, 'show'])->where('event', '[^/]+')->name('events.show');
Route::post('events/{event}/registrations', [EventController::class, 'register'])->where('event', '[^/]+')->middleware('throttle:10,10')->name('events.register');
Route::get('event-registrations/{token}', [EventRegistrationController::class, 'showByToken'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:30,1')->name('event-registrations.show');
Route::post('event-registrations/{token}/cancel', [EventRegistrationController::class, 'cancelByToken'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:10,1')->name('event-registrations.cancel');

// ---- Partners -----------------------------------------------------------------
Route::get('partners', [PartnerController::class, 'index'])->name('partners.index');
Route::post('partners/inquiries', [PartnerController::class, 'inquire'])->middleware('throttle:5,10')->name('partners.inquiries.store');
Route::get('partners/{partner}', [PartnerController::class, 'show'])->where('partner', '[^/]+')->name('partners.show');
Route::post('partners/{partner}/clicks', [PartnerController::class, 'click'])->where('partner', '[^/]+')->middleware('throttle:60,1')->name('partners.clicks.store');

// ---- Contact + newsletter -----------------------------------------------------
Route::post('contact', [ContactController::class, 'contact'])->middleware('throttle:5,10')->name('contact.store');
Route::post('newsletter', [ContactController::class, 'newsletter'])->middleware('throttle:10,10')->name('newsletter.store');

// ---- Mine ---------------------------------------------------------------------
Route::middleware('auth:sanctum')->group(function () {
    Route::get('me/stay-requests', [StayRequestController::class, 'mine'])->name('me.stay-requests');
    Route::get('me/event-registrations', [EventRegistrationController::class, 'mine'])->name('me.event-registrations');
    Route::post('me/event-registrations/{registration}/cancel', [EventRegistrationController::class, 'cancelMine'])->whereNumber('registration')->middleware('throttle:10,1')->name('me.event-registrations.cancel');
});
