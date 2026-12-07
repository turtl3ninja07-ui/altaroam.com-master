<?php

use App\Admin\Registry;
use App\Http\Controllers\Admin\AiEcosystemController;
use App\Http\Controllers\Admin\AiRouteController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HomepageController;
use App\Http\Controllers\Admin\Imports\RefugeCsvController;
use App\Http\Controllers\Admin\Imports\TrailNetworkImportController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\NewsletterExportController;
use App\Http\Controllers\Admin\OsmController;
use Illuminate\Support\Facades\Route;

// /admin — replaces wp-admin. Loaded from bootstrap/app.php with
// web + auth + can:admin (editors & admins), prefix "admin", names "admin.*".

Route::get('/', DashboardController::class)->name('dashboard');

Route::get('homepage', [HomepageController::class, 'edit'])->name('homepage.edit');
Route::put('homepage', [HomepageController::class, 'update'])->name('homepage.update');

Route::get('newsletter/export', NewsletterExportController::class)->name('newsletter.export');

Route::get('media', [MediaController::class, 'index'])->name('media.index');
Route::get('media/picker', [MediaController::class, 'picker'])->name('media.picker');
Route::post('media', [MediaController::class, 'store'])->name('media.store');
Route::put('media/{media}', [MediaController::class, 'update'])->name('media.update');
Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

Route::prefix('ai')->name('ai.')->group(function () {
    Route::get('ecosystem', [AiEcosystemController::class, 'index'])->name('ecosystem');
    Route::post('ecosystem/scan', [AiEcosystemController::class, 'scan'])->name('ecosystem.scan');
    Route::post('ecosystem/create', [AiEcosystemController::class, 'create'])->name('ecosystem.create');
    Route::get('routes', [AiRouteController::class, 'index'])->name('routes');
    Route::post('routes/analyze', [AiRouteController::class, 'analyze'])->name('routes.analyze');
    Route::post('routes/generate', [AiRouteController::class, 'generate'])->name('routes.generate');
    Route::post('routes/create', [AiRouteController::class, 'create'])->name('routes.create');
});

// Bulk import tools (trail networks, refuge CSV)
Route::prefix('imports')->name('imports.')->group(function () {
    Route::get('trail-network', [TrailNetworkImportController::class, 'index'])->name('trail-network.index');
    Route::post('trail-network', [TrailNetworkImportController::class, 'store'])->name('trail-network.store');
    Route::get('trail-network/{import}', [TrailNetworkImportController::class, 'show'])->name('trail-network.show')->whereNumber('import');
    Route::get('trail-network/{import}/status', [TrailNetworkImportController::class, 'status'])->name('trail-network.status')->whereNumber('import');
    Route::get('refuges', [RefugeCsvController::class, 'index'])->name('refuges.index');
    Route::get('refuges/export', [RefugeCsvController::class, 'export'])->name('refuges.export');
    Route::post('refuges/preview', [RefugeCsvController::class, 'preview'])->name('refuges.preview');
    Route::post('refuges/apply', [RefugeCsvController::class, 'apply'])->name('refuges.apply');
});

// OpenStreetMap pipeline (app/Services/Osm): run history, queued triggers, refuge match review
Route::prefix('osm')->name('osm.')->group(function () {
    Route::get('/', [OsmController::class, 'index'])->name('index');
    Route::post('run/{task}', [OsmController::class, 'run'])->name('run');
    Route::get('runs/{run}', [OsmController::class, 'show'])->name('runs.show');
    Route::get('refuges', [OsmController::class, 'refuges'])->name('refuges');
    Route::post('refuges/{refuge:id}/accept', [OsmController::class, 'accept'])->name('refuges.accept');
    Route::post('refuges/{refuge:id}/reject', [OsmController::class, 'reject'])->name('refuges.reject');
    Route::post('refuges/{refuge:id}/manual', [OsmController::class, 'manual'])->name('refuges.manual');
    Route::post('refuges/{refuge:id}/reset', [OsmController::class, 'reset'])->name('refuges.reset');
});

// Generic resources: admin.{slug}.index|create|store|edit|update|destroy|action
Registry::routes();
