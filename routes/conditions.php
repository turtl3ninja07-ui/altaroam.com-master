<?php

use App\Http\Controllers\Conditions\ConditionsController;
use App\Http\Controllers\Conditions\TrailReportController;
use Illuminate\Support\Facades\Route;

/*
| Live conditions (Open-Meteo JSON for the weather cards) and web trail reports.
| Must be loaded with the `web` middleware (session + CSRF + auth for reports):
|   Route::middleware('web')->group(base_path('routes/conditions.php'));
| Trail reports are additionally limited to 5 successful submissions per user per hour
| (TrailReportController::MAX_PER_HOUR). Locale-neutral URLs; the pages pass their locale where it matters.
*/

Route::get('conditions/route/{trail:slug}', [ConditionsController::class, 'route'])
    ->middleware('throttle:60,1')->name('conditions.route');
Route::get('conditions/refuge/{refuge:slug}', [ConditionsController::class, 'refuge'])
    ->middleware('throttle:60,1')->name('conditions.refuge');

Route::post('routes/{trail:slug}/reports', [TrailReportController::class, 'store'])
    ->middleware(['auth', 'throttle:20,1'])->name('routes.reports.store');
