<?php

use App\Http\Controllers\App\Community\HikeLogController;
use App\Http\Controllers\App\Community\MyRouteController;
use App\Http\Controllers\App\Community\ProfileController;
use App\Http\Controllers\App\Community\RatingController;
use App\Http\Controllers\App\Community\RegionFollowController;
use App\Http\Controllers\App\Community\SaveController;
use App\Http\Controllers\App\Community\TrailReportController;
use App\Http\Controllers\App\Community\UserController;
use Illuminate\Support\Facades\Route;

/*
 * App API — community endpoints (included from routes/app_api.php, prefix api/app/v1, names app.v1.*).
 * {route} in routes/{route}/… is the numeric route id (the website slug also works, published routes only);
 * {route} in me/routes/{route} is always the id (own routes; editors any); {log} a hike log id; {region} a route region id.
 * Write limits shared with the website (hike logs 10/h, trail reports 5/h) live in App\Support\Community.
 */

// ---- Public (a token, when sent, personalises the rating summary) --------------------
Route::get('users/{username}', [UserController::class, 'show'])->name('users.show');
Route::get('routes/{route}/hikes', [HikeLogController::class, 'index'])->name('routes.hikes.index');
Route::get('routes/{route}/photos', [HikeLogController::class, 'photos'])->name('routes.photos');
Route::get('routes/{route}/rating', [RatingController::class, 'show'])->name('routes.rating.show');
Route::get('routes/{route}/reports', [TrailReportController::class, 'index'])->name('routes.reports.index');

Route::middleware('auth:sanctum')->group(function () {
    // Profile
    Route::patch('me', [ProfileController::class, 'update'])->name('me.update');
    Route::post('me/avatar', [ProfileController::class, 'storeAvatar'])->middleware('throttle:30,1')->name('me.avatar.store');
    Route::delete('me/avatar', [ProfileController::class, 'destroyAvatar'])->name('me.avatar.destroy');
    Route::put('me/password', [ProfileController::class, 'password'])->middleware('throttle:app-auth')->name('me.password');

    // My routes (Contributor Hub)
    Route::get('me/routes', [MyRouteController::class, 'index'])->name('me.routes.index');
    Route::post('me/routes', [MyRouteController::class, 'store'])->middleware('throttle:30,1')->name('me.routes.store');
    Route::post('me/routes/import-wikiloc', [MyRouteController::class, 'importWikiloc'])->middleware('throttle:10,1')->name('me.routes.wikiloc');
    Route::prefix('me/routes/{route:id}')->whereNumber('route')->name('me.routes.')->group(function () {
        Route::get('/', [MyRouteController::class, 'show'])->name('show');
        Route::patch('/', [MyRouteController::class, 'update'])->name('update');
        Route::delete('/', [MyRouteController::class, 'destroy'])->name('destroy');
        Route::post('submit', [MyRouteController::class, 'submit'])->name('submit');
        Route::post('images', [MyRouteController::class, 'uploadImage'])->middleware('throttle:60,1')->name('images');
        Route::post('gpx', [MyRouteController::class, 'uploadGpx'])->middleware('throttle:30,1')->name('gpx');
    });

    // Hike logs
    Route::post('routes/{route}/hikes', [HikeLogController::class, 'store'])->middleware('throttle:20,1')->name('routes.hikes.store');
    Route::get('me/hikes', [HikeLogController::class, 'mine'])->name('me.hikes.index');
    Route::get('me/hikes/{log}', [HikeLogController::class, 'show'])->whereNumber('log')->name('me.hikes.show');
    Route::patch('me/hikes/{log}', [HikeLogController::class, 'update'])->whereNumber('log')->name('me.hikes.update');
    Route::delete('me/hikes/{log}', [HikeLogController::class, 'destroy'])->whereNumber('log')->name('me.hikes.destroy');
    Route::post('hikes/{log}/report', [HikeLogController::class, 'report'])->whereNumber('log')->middleware('throttle:10,1')->name('hikes.report');

    // Ratings
    Route::put('routes/{route}/rating', [RatingController::class, 'update'])->middleware('throttle:30,1')->name('routes.rating.update');

    // Saved routes (shared favourites)
    Route::get('me/saved', [SaveController::class, 'index'])->name('me.saved');
    Route::put('routes/{route}/save', [SaveController::class, 'store'])->middleware('throttle:60,1')->name('routes.save');
    Route::delete('routes/{route}/save', [SaveController::class, 'destroy'])->middleware('throttle:60,1')->name('routes.unsave');

    // Region follows
    Route::get('me/follows', [RegionFollowController::class, 'index'])->name('me.follows');
    Route::put('regions/{region}/follow', [RegionFollowController::class, 'store'])->whereNumber('region')->middleware('throttle:30,1')->name('regions.follow');
    Route::delete('regions/{region}/follow', [RegionFollowController::class, 'destroy'])->whereNumber('region')->middleware('throttle:30,1')->name('regions.unfollow');

    // Trail reports
    Route::post('routes/{route}/reports', [TrailReportController::class, 'store'])->middleware('throttle:20,1')->name('routes.reports.store');
});
