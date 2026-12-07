<?php

use App\Http\Controllers\OfflineController;
use App\Http\Middleware\AppApiLocale;
use App\Http\Middleware\LegacyQueryRedirects;
use App\Http\Middleware\NoIndexStaging;
use App\Http\Middleware\OpenDataResponse;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SiteGate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Mobile API: byte-compatible with the legacy /wp-json/altaroam-mobile/v1 (no session, no CSRF)
            Route::middleware('api')->group(base_path('routes/mobile.php'));
            // Public open data API (read-only, CORS GET, rate limited); docs at /developers
            Route::middleware(['api', 'throttle:open-data', OpenDataResponse::class])->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api_v1.php'));
            // App API for the AltaRoam mobile app (Sanctum bearer tokens, JSON only); docs at /docs/app-api
            Route::middleware(['api', AppApiLocale::class, 'throttle:app-api'])->prefix('api/app/v1')->name('app.v1.')->group(base_path('routes/app_api.php'));
            // Frameable widgets (/embed/*): web group without session/CSRF (cacheable, third-party iframes)
            Route::middleware('web')->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class])
                ->group(base_path('routes/embed.php'));
            // Service worker for offline route pages (no session / gate: it must be fetchable as a script)
            Route::get('sw.js', [OfflineController::class, 'serviceWorker'])->name('offline.sw');
            Route::group([], base_path('routes/legacy.php'));
            Route::group([], base_path('routes/seo.php'));
            Route::middleware('web')->group(base_path('routes/conditions.php'));
            Route::middleware(['web', 'auth'])->group(base_path('routes/dashboard.php'));
            Route::middleware(['web', 'auth', 'can:admin'])->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Staging (non-production or gated): X-Robots-Tag noindex on every response
        $middleware->append(NoIndexStaging::class);
        $middleware->alias(['locale' => SetLocale::class]);
        $middleware->web(append: [SiteGate::class, LegacyQueryRedirects::class]);
        // The gate must run before auth redirects (it needs the session, nothing else)
        $middleware->appendToPriorityList(StartSession::class, SiteGate::class);
        $middleware->redirectGuestsTo(fn () => route('home', ['login' => 1]));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
