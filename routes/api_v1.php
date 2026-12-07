<?php

use App\Http\Controllers\Api\V1\GeoJsonController;
use App\Http\Controllers\Api\V1\IndexController;
use App\Http\Controllers\Api\V1\RefugesController;
use App\Http\Controllers\Api\V1\RegionsController;
use App\Http\Controllers\Api\V1\RoutesController;
use App\Http\Controllers\Api\V1\WaterPointsController;
use Illuminate\Support\Facades\Route;

/*
| Public open data API, read-only and versioned (docs: /developers).
| Loaded with the `api` group (no session, no site gate) from bootstrap/app.php,
| prefixed /api/v1 and named api.v1.*. Separate from the mobile API
| (/wp-json/altaroam-mobile/v1, routes/mobile.php), which it never touches.
*/
Route::get('/', IndexController::class)->name('index');

Route::get('routes', [RoutesController::class, 'index'])->name('routes.index');
Route::get('routes/{slug}', [RoutesController::class, 'show'])->name('routes.show');
Route::get('routes/{slug}/geojson', [RoutesController::class, 'geojson'])->name('routes.geojson');
Route::get('routes/{slug}/gpx', [RoutesController::class, 'gpx'])->name('routes.gpx');

Route::get('refuges', [RefugesController::class, 'index'])->name('refuges.index');
Route::get('refuges/{slug}', [RefugesController::class, 'show'])->name('refuges.show');

Route::get('regions', RegionsController::class)->name('regions');
Route::get('water-points', [WaterPointsController::class, 'index'])->name('water-points.index');

Route::get('geojson/routes', [GeoJsonController::class, 'routes'])->name('geojson.routes');
Route::get('geojson/refuges', [GeoJsonController::class, 'refuges'])->name('geojson.refuges');
Route::get('geojson/water-points', [GeoJsonController::class, 'waterPoints'])->name('geojson.water-points');

Route::fallback(fn () => response()->json(['message' => 'Not found. See '.lroute('developers', [], 'en')], 404))->name('fallback');
