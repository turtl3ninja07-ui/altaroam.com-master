<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** App API (/api/app/v1, routes/app_api.php): rate limits and the OpenAPI docs (Scramble, /docs/app-api). */
class AppApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('app-api', fn (Request $request) => Limit::perMinute(180)->by('app|'.($request->user()?->id ?? $request->ip())));
        // Login, sign-up and password reset: per IP
        RateLimiter::for('app-auth', fn (Request $request) => Limit::perMinute(10)->by('app-auth|'.$request->ip()));

        Scramble::configure()
            ->routes(fn ($route) => str_starts_with($route->uri, 'api/app/v1'))
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(SecurityScheme::http('bearer'));
            });
    }
}
