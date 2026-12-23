<?php

use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\EcosystemDashboardController;
use App\Http\Controllers\Dashboard\EventDashboardController;
use App\Http\Controllers\Dashboard\ProfileController;
use App\Http\Controllers\Dashboard\RefugeManagerController;
use App\Http\Controllers\Dashboard\RouteController;
use App\Http\Controllers\Dashboard\TrailStewardshipController;
use App\Http\Middleware\DashboardLocale;
use Illuminate\Support\Facades\Route;

// Logged-in areas (contributor hub, EcoSystem profile editor); Greek URLs like the legacy site.
// Loaded with the web + auth middleware from bootstrap/app.php. The UI language follows users.locale.
Route::middleware(DashboardLocale::class)->group(function () {
    // Contributor Hub
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('dashboard')->name('dashboard.')->group(function () {
        Route::get('routes', [RouteController::class, 'index'])->name('routes.index');
        Route::get('routes/new', [RouteController::class, 'create'])->name('routes.create');
        Route::post('routes', [RouteController::class, 'store'])->name('routes.store');
        Route::post('routes/autosave', [RouteController::class, 'autosave'])->middleware('throttle:60,1')->name('routes.autosave');
        Route::get('routes/{trail:id}/edit', [RouteController::class, 'edit'])->whereNumber('trail')->name('routes.edit');
        Route::put('routes/{trail:id}', [RouteController::class, 'update'])->whereNumber('trail')->name('routes.update');
        Route::post('media', [RouteController::class, 'uploadImage'])->middleware('throttle:60,1')->name('media.store');
        Route::post('stage-gpx', [RouteController::class, 'uploadStageGpx'])->middleware('throttle:60,1')->name('stage-gpx.store');
        Route::post('import/wikiloc', [RouteController::class, 'wikiloc'])->middleware('throttle:10,1')->name('import.wikiloc');

        Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');

        // Refuge managers: stay requests + availability calendar
        Route::get('refuges', [RefugeManagerController::class, 'index'])->name('refuges.index');
        Route::get('refuges/{refuge:id}', [RefugeManagerController::class, 'show'])->whereNumber('refuge')->name('refuges.show');
        Route::patch('refuges/{refuge:id}/requests/{stay}', [RefugeManagerController::class, 'updateRequest'])->whereNumber(['refuge', 'stay'])->name('refuges.requests.update');
        Route::post('refuges/{refuge:id}/availability', [RefugeManagerController::class, 'storeAvailability'])->whereNumber('refuge')->name('refuges.availability.store');
        Route::delete('refuges/{refuge:id}/availability/{availability}', [RefugeManagerController::class, 'destroyAvailability'])->whereNumber(['refuge', 'availability'])->name('refuges.availability.destroy');

        // Events (EcoSystem organisations and staff)
        Route::get('events', [EventDashboardController::class, 'index'])->name('events.index');
        Route::get('events/new', [EventDashboardController::class, 'create'])->name('events.create');
        Route::post('events', [EventDashboardController::class, 'store'])->name('events.store');
        Route::get('events/{event:id}/edit', [EventDashboardController::class, 'edit'])->whereNumber('event')->name('events.edit');
        Route::put('events/{event:id}', [EventDashboardController::class, 'update'])->whereNumber('event')->name('events.update');
        Route::delete('events/{event:id}', [EventDashboardController::class, 'destroy'])->whereNumber('event')->name('events.destroy');
        Route::get('events/{event:id}/registrations', [EventDashboardController::class, 'registrations'])->whereNumber('event')->name('events.registrations');
        Route::patch('events/{event:id}/registrations/{registration:id}', [EventDashboardController::class, 'updateRegistration'])->whereNumber(['event', 'registration'])->name('events.registrations.update');
    });

    // EcoSystem Dashboard
    Route::get('ecosystem-dashboard', [EcosystemDashboardController::class, 'index'])->name('ecosystem.dashboard');

    // {member} is an organization_members row (checked against the profile in the controller)
    Route::prefix('ecosystem-dashboard/profiles')->name('ecosystem.dashboard.')->withoutScopedBindings()->group(function () {
        Route::get('new', [EcosystemDashboardController::class, 'create'])->name('create');
        Route::post('/', [EcosystemDashboardController::class, 'store'])->name('store');
        Route::get('{organization:id}/edit', [EcosystemDashboardController::class, 'edit'])->whereNumber('organization')->name('edit');
        Route::put('{organization:id}', [EcosystemDashboardController::class, 'update'])->whereNumber('organization')->name('update');
        Route::delete('{organization:id}', [EcosystemDashboardController::class, 'destroy'])->whereNumber('organization')->name('destroy');
        Route::post('{organization:id}/media', [EcosystemDashboardController::class, 'uploadImage'])->whereNumber('organization')->middleware('throttle:60,1')->name('media');

        Route::post('{organization:id}/members', [EcosystemDashboardController::class, 'addMember'])->name('members.store');
        Route::patch('{organization:id}/members/{member}', [EcosystemDashboardController::class, 'updateMember'])->name('members.update');
        Route::post('{organization:id}/members/{member}/approve', [EcosystemDashboardController::class, 'approveMember'])->name('members.approve');
        Route::post('{organization:id}/members/{member}/reject', [EcosystemDashboardController::class, 'rejectMember'])->name('members.reject');
        Route::delete('{organization:id}/members/{member}', [EcosystemDashboardController::class, 'removeMember'])->name('members.destroy');

        // Partner trail stewardship: Trail Passport fields of the routes the organization manages
        Route::put('{organization:id}/trails/{trail:id}', [TrailStewardshipController::class, 'update'])
            ->whereNumber(['organization', 'trail'])->middleware('throttle:60,1')->name('trails.update');
    });
});
