<?php

namespace App\Support\Seo;

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The indexable public content, shared by the sitemap, llms.txt, JSON-LD and
 * the preflight check. Only published content; drafts, autosaves, demo
 * profiles and anything flagged noindex in meta are left out.
 */
class PublicContent
{
    public static function routes(): Builder
    {
        return Route::query()
            ->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('demo_mode')->orWhere('demo_mode', false))
            ->where(fn ($q) => $q->whereNull('is_autosave_draft')->orWhere('is_autosave_draft', false))
            ->orderByDesc('published_at')->orderByDesc('id');
    }

    public static function refuges(): Builder
    {
        return Refuge::query()->where('status', 'published')->orderBy('title');
    }

    public static function guides(): Builder
    {
        return Guide::query()->where('status', 'published')->orderByDesc('published_at')->orderByDesc('id');
    }

    public static function actions(): Builder
    {
        return Action::query()->where('status', 'published')->orderByDesc('starts_on')->orderByDesc('id');
    }

    /** Same rule as Ecosystem::isPublic(). */
    public static function organizations(): Builder
    {
        return Organization::query()
            ->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('demo_mode')->orWhere('demo_mode', false))
            ->where(fn ($q) => $q->whereNull('dashboard_status')->orWhereNotIn('dashboard_status', ['demo', 'hidden']))
            ->orderBy('title');
    }

    /** Contributors with at least one public route (their passport page). */
    public static function authors(): Builder
    {
        return User::query()
            ->whereNotNull('slug')->where('slug', '!=', '')
            ->whereIn('id', self::routes()->reorder()->select('user_id'))
            ->withMax(['routes as routes_updated_at' => fn ($q) => $q->where('status', 'published')], 'updated_at')
            ->orderBy('id');
    }

    /** Drops rows whose legacy meta carries a noindex flag. */
    public static function indexable(Collection $items): Collection
    {
        return $items->reject(fn (Model $m) => self::isNoindex($m))->values();
    }

    public static function isNoindex(Model $model): bool
    {
        $meta = $model->getAttribute('meta');
        if (! is_array($meta)) {
            return false;
        }
        $robots = $meta['noindex'] ?? $meta['robots'] ?? $meta['rank_math_robots'] ?? null;

        return $robots === true || $robots === 1 || $robots === '1'
            || (is_string($robots) && str_contains(strtolower($robots), 'noindex'))
            || (is_array($robots) && in_array('noindex', $robots, true));
    }

    /** Whether a bound model is public (used for JSON-LD on error pages / previews). */
    public static function isPublic(Model $model): bool
    {
        $query = match (true) {
            $model instanceof Route => self::routes(),
            $model instanceof Refuge => self::refuges(),
            $model instanceof Guide => self::guides(),
            $model instanceof Action => self::actions(),
            $model instanceof Organization => self::organizations(),
            $model instanceof User => self::authors(),
            default => null,
        };

        return $query && ! self::isNoindex($model) && $query->reorder()->whereKey($model->getKey())->exists();
    }
}
