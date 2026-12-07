<?php

namespace App\Providers;

use App\Console\Commands\Preflight;
use App\Models\Action;
use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Refuge;
use App\Models\Route as RouteModel;
use App\Models\RouteCollection;
use App\Models\RouteRegion;
use App\Models\Translation;
use App\Models\User;
use App\Support\Seo\SeoCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/** Crawler files (routes/seo.php), staging noindex header and SEO cache invalidation. */
class SeoServiceProvider extends ServiceProvider
{
    /** Saving/deleting any of these changes the sitemap / llms output. */
    private const MODELS = [
        RouteModel::class, Refuge::class, Guide::class, GuideSection::class, Action::class,
        Organization::class, User::class, Page::class, Translation::class, RouteRegion::class, Media::class, RouteCollection::class,
    ];

    public function boot(): void
    {
        // Heartbeat for `altaroam:preflight` (a recently processed queue job)
        Queue::after(fn () => Cache::forever(Preflight::QUEUE_HEARTBEAT, now()->timestamp));

        foreach (self::MODELS as $model) {
            if (class_exists($model)) {
                $model::saved(fn () => SeoCache::flush());
                $model::deleted(fn () => SeoCache::flush());
            }
        }
    }
}
