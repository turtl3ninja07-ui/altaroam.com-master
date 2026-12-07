<?php

namespace App\Providers;

use App\Models\Media;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route as RouteModel;
use App\Models\RouteGpxFile;
use App\Models\RouteRegion;
use App\Models\Translation;
use App\Models\WaterPoint;
use App\Support\OpenData\OpenData;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Open data API (/api/v1): rate limiter and cache invalidation; embeds and offline share nothing here. */
class OpenDataServiceProvider extends ServiceProvider
{
    /** Saving/deleting any of these changes API output. */
    private const MODELS = [
        RouteModel::class, RouteGpxFile::class, Refuge::class, WaterPoint::class,
        RouteRegion::class, RefugeRegion::class, Translation::class, Media::class,
    ];

    public function boot(): void
    {
        RateLimiter::for('open-data', fn (Request $request) => Limit::perMinute(max(1, (int) config('altaroam.open_data.rate_limit', 60)))
            ->by('open-data|'.$request->ip())
            ->response(fn (Request $request, array $headers) => response()->json([
                'message' => 'Too many requests. The AltaRoam open data API allows '.config('altaroam.open_data.rate_limit', 60).' requests per minute.',
            ], 429, $headers + ['Access-Control-Allow-Origin' => '*'])));

        foreach (self::MODELS as $model) {
            $model::saved(fn () => OpenData::flush());
            $model::deleted(fn () => OpenData::flush());
        }
    }
}
