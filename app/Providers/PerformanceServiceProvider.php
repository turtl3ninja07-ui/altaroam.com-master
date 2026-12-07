<?php

namespace App\Providers;

use App\Models\Action;
use App\Models\Event;
use App\Models\Guide;
use App\Models\LocalPartner;
use App\Models\Media;
use App\Models\NewsletterSubscriber;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Page;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteCollection;
use App\Models\TrailReport;
use App\Models\Translation;
use App\Models\User;
use App\Models\UserReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use App\Support\Perf\AdminCounts;
use App\Support\Perf\Cached;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * Invalidation of the cached page aggregates (App\Support\Perf\Cached):
 * homepage block IDs + copy, route-region counts and admin counters are
 * dropped whenever a model they are built from is saved, deleted or restored.
 */
class PerformanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->on([Action::class, Organization::class, Page::class, Media::class], fn () => Cached::forget('home'));
        $this->on([Route::class], fn () => Cached::forget('routes.regions'));
        $this->on([Route::class, RouteCollection::class], fn () => Cached::forget('collections.season'));
        // Route page blocks skip their query when there is nothing to show anywhere
        $this->on([Event::class], fn () => Cached::forget('events.route_ids'));
        $this->on([LocalPartner::class], fn () => Cached::forget('partners.any'));

        $this->on([
            Route::class, Refuge::class, Guide::class, Action::class, Organization::class, User::class,
            NewsletterSubscriber::class, TrailReport::class, WaterPoint::class, WaterReport::class,
            UserReport::class, OrganizationMember::class,
        ], fn () => Cached::forget(AdminCounts::KEY));

        // Translations feed the cached homepage blocks (titles are re-queried, but the editable copy is cached)
        $this->on([Translation::class], function (Translation $t) {
            if (in_array($t->translatable_type, [(new Action)->getMorphClass(), (new Page)->getMorphClass(), (new Organization)->getMorphClass()], true)) {
                Cached::forget('home');
            }
        });
    }

    /** @param  array<class-string<Model>>  $models */
    private function on(array $models, callable $callback): void
    {
        foreach ($models as $model) {
            $model::saved($callback);
            $model::deleted($callback);
            if (method_exists($model, 'restored')) {
                $model::restored($callback);
            }
        }
    }
}
