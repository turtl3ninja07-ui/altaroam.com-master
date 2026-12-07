<?php

use App\Http\Controllers\EmbedController;
use Illuminate\Support\Facades\Route;

/*
| Embeddable widgets for third-party sites (<iframe src="/embed/routes/{slug}">).
| Loaded from bootstrap/app.php with the web group minus session/CSRF; the
| site gate lets /embed/* through when config('altaroam.embeds_public') is
| true and SecurityHeaders allows framing by any origin for these paths only.
| Query: ?lang=el|en&height=480&profile=1|0&theme=dark|light
*/
Route::prefix('embed')->name('embed.')->middleware('throttle:240,1')->group(function () {
    Route::get('routes/{slug}', [EmbedController::class, 'route'])->name('routes');
    Route::get('routes/{slug}/map.json', [EmbedController::class, 'routeMap'])->name('routes.map');
    Route::get('refuges/{slug}', [EmbedController::class, 'refuge'])->name('refuges');
});
