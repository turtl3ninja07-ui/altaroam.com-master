<?php

use App\Http\Controllers\Mobile\AuthController;
use App\Http\Controllers\Mobile\FieldController;
use App\Http\Controllers\Mobile\MeController;
use App\Http\Controllers\Mobile\RoutesController;
use App\Http\Controllers\Mobile\SubmissionController;
use App\Http\Controllers\Mobile\TogetherController;
use App\Http\Middleware\MobileApi;
use App\Mobile\MobileError;
use Illuminate\Support\Facades\Route;

/*
 * Mobile API, byte-compatible with the legacy WordPress plugin altaroam-mobile-api 1.1.2
 * (namespace altaroam-mobile/v1). Loaded with the `api` middleware group: no session, no CSRF.
 * Contract: _legacy/specs/03-mobile-api.md
 */
Route::prefix('wp-json/altaroam-mobile/v1')->middleware(MobileApi::class)->name('mobile.')->group(function () {
    Route::get('status', [RoutesController::class, 'status'])->name('status');
    Route::get('content', [RoutesController::class, 'content'])->name('content');
    Route::get('collections', [RoutesController::class, 'collections'])->name('collections');

    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    Route::match(['GET', 'POST'], 'favorites', [MeController::class, 'favorites'])->name('favorites');
    Route::get('me/state', [MeController::class, 'state'])->name('me.state');
    Route::match(['POST', 'DELETE'], 'me/completed', [MeController::class, 'completed'])->name('me.completed');
    Route::match(['POST', 'DELETE'], 'me/notes', [MeController::class, 'notesUpdate'])->name('me.notes');
    Route::match(['POST', 'PUT', 'PATCH', 'DELETE'], 'me/draft', [MeController::class, 'draft'])->name('me.draft');
    Route::get('me/outings', [TogetherController::class, 'myOutings'])->name('me.outings');

    Route::get('routes', [RoutesController::class, 'index'])->name('routes');
    Route::post('routes/create', [SubmissionController::class, 'create'])->name('routes.create');
    Route::get('routes/mine', [SubmissionController::class, 'mine'])->name('routes.mine');
    Route::get('routes/nearby', [RoutesController::class, 'nearby'])->name('routes.nearby');
    Route::get('routes/{id}', [RoutesController::class, 'show'])->whereNumber('id')->name('routes.show');
    Route::get('routes/{id}/reports', [FieldController::class, 'reports'])->whereNumber('id')->name('routes.reports');
    Route::post('routes/{id}/reports', [FieldController::class, 'createReport'])->whereNumber('id')->name('routes.reports.store');
    Route::get('routes/{id}/water-points', [FieldController::class, 'waterPoints'])->whereNumber('id')->name('routes.water');
    Route::get('routes/{id}/intelligence', [RoutesController::class, 'intelligence'])->whereNumber('id')->name('routes.intelligence');
    Route::get('routes/{id}/outings', [TogetherController::class, 'routeOutings'])->whereNumber('id')->name('routes.outings');
    Route::post('routes/{id}/outings', [TogetherController::class, 'createOuting'])->whereNumber('id')->name('routes.outings.store');
    Route::post('water-points/{id}/reports', [FieldController::class, 'createWaterReport'])->whereNumber('id')->name('water.reports.store');

    Route::post('outings/{id}/interest', [TogetherController::class, 'interest'])->whereNumber('id')->name('outings.interest');
    Route::get('outings/{id}/interests', [TogetherController::class, 'interests'])->whereNumber('id')->name('outings.interests');
    Route::post('outings/{id}/interests/{interestId}', [TogetherController::class, 'decide'])->whereNumber(['id', 'interestId'])->name('outings.decide');
    Route::post('outings/{id}/action', [TogetherController::class, 'action'])->whereNumber('id')->name('outings.action');
    Route::match(['GET', 'POST'], 'outings/{id}/messages', [TogetherController::class, 'messages'])->whereNumber('id')->name('outings.messages');

    Route::post('safety/user', [TogetherController::class, 'safety'])->name('safety');
    Route::post('emergency-cards', [TogetherController::class, 'createCard'])->name('emergency.store');
    Route::get('emergency-cards/{token}', [TogetherController::class, 'card'])->where('token', '[A-Za-z0-9_-]{20,64}')->name('emergency.show');

    // CORS preflight for every path (the middleware answers it), and WP's rest_no_route for anything else
    Route::options('{path?}', fn () => response('', 204))->where('path', '.*')->name('preflight');
    Route::any('{path?}', fn () => throw MobileError::noRoute())->where('path', '.*')->name('fallback');
});
