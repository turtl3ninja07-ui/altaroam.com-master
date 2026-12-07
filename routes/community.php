<?php

use App\Http\Controllers\Community\HikeLogController;
use App\Http\Controllers\Community\HikePhotoController;
use App\Http\Controllers\Community\RatingController;
use App\Http\Controllers\Community\RegionFollowController;
use App\Http\Controllers\Community\SaveController;
use App\Http\Controllers\Dashboard\CommunityController;
use App\Http\Middleware\DashboardLocale;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

/*
| Community: hike logs, ratings, saved routes, region follows, photo map layer.
| Loaded by App\Providers\HikeCommunityServiceProvider. Locale-neutral URLs;
| forms post a `locale` field so redirects and messages use the page language.
*/

Route::middleware('web')->group(function () {
    Route::get('routes/{trail:slug}/photos.json', HikePhotoController::class)
        ->middleware('throttle:120,1')->name('routes.photos');

    Route::middleware('auth')->group(function () {
        Route::post('routes/{trail:slug}/hikes', [HikeLogController::class, 'store'])
            ->middleware('throttle:20,1')->name('routes.hikes.store');
        Route::post('routes/{trail:slug}/rating', [RatingController::class, 'store'])
            ->middleware('throttle:30,1')->name('routes.rating.store');
        Route::post('routes/{trail:slug}/save', [SaveController::class, 'toggle'])
            ->middleware('throttle:60,1')->name('routes.save');
        Route::post('hikes/{log}/report', [HikeLogController::class, 'report'])
            ->whereNumber('log')->middleware('throttle:10,1')->name('hikes.report');
        Route::post('regions/{region}/follow', [RegionFollowController::class, 'toggle'])
            ->whereNumber('region')->middleware('throttle:30,1')->name('regions.follow');

        Route::middleware(DashboardLocale::class)->prefix('dashboard')->name('dashboard.')->group(function () {
            Route::get('hikes', [CommunityController::class, 'hikes'])->name('hikes.index');
            Route::get('hikes/{log}/edit', [CommunityController::class, 'edit'])->whereNumber('log')->name('hikes.edit');
            Route::put('hikes/{log}', [CommunityController::class, 'update'])->whereNumber('log')->name('hikes.update');
            Route::delete('hikes/{log}', [CommunityController::class, 'destroy'])->whereNumber('log')->name('hikes.destroy');
            Route::get('saved', [CommunityController::class, 'saved'])->name('saved');
        });
    });

    // Signed one-click "stop following this region" from the region emails (GET link + RFC 8058 POST)
    Route::match(['get', 'post'], 'regions/unfollow/{user}/{region}', [RegionFollowController::class, 'unsubscribe'])
        ->whereNumber(['user', 'region'])
        ->middleware(['signed', 'throttle:30,1'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->name('regions.unfollow');
});
