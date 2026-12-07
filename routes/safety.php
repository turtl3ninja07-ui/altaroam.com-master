<?php

use App\Http\Controllers\Safety\HikePlanController;
use Illuminate\Support\Facades\Route;

/*
| "Share my hike" form posts and manage actions (locale-neutral; the plan keeps its locale).
| The public share/manage pages are localized and live in routes/web.php (hike.show, hike.manage).
| Loaded by App\Providers\SafetyServiceProvider.
*/

Route::middleware('web')->group(function () {
    Route::post('routes/{trail:slug}/hike', [HikePlanController::class, 'store'])
        ->middleware('throttle:10,10')->name('hike.store');

    Route::post('hike/{plan}/manage/{secret}/finish', [HikePlanController::class, 'finish'])
        ->middleware('throttle:30,1')->name('hike.finish');
    Route::post('hike/{plan}/manage/{secret}/extend', [HikePlanController::class, 'extend'])
        ->middleware('throttle:30,1')->name('hike.extend');
});
