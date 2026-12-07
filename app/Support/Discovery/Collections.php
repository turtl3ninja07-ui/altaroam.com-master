<?php

namespace App\Support\Discovery;

use App\Models\Route;
use App\Models\RouteCollection;
use App\Support\Perf\Cached;
use App\Support\RoutePresenter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * Route collections for /collections: the seasonal ones are generated from
 * the rules in config/collections.php; hand-picked ones are published rows of
 * route_collections (with their collection_route pivot). A route_collections
 * row whose slug matches a seasonal rule overrides its title/description/image.
 */
final class Collections
{
    private const TEXT_FIELDS = ['title', 'excerpt', 'overview', 'description', 'highlights', 'season', 'route_type', 'suitable_for'];

    /**
     * Every public collection, seasonal first (config order), then curated.
     *
     * @return Collection<string, array{slug: string, type: string, months: list<int>, icon: ?string, title: string, intro: string, model: ?RouteCollection}>
     */
    public static function all(): Collection
    {
        $rows = RouteCollection::query()->where('status', 'published')->with(['translations', 'thumbnail'])
            ->orderBy('sort')->orderBy('title')->get()->keyBy('slug');

        $seasonal = collect(config('collections', []))->map(function (array $rule, string $slug) use ($rows) {
            $row = $rows->get($slug);

            return [
                'slug' => $slug,
                'type' => 'seasonal',
                'months' => array_map('intval', $rule['months'] ?? []),
                'icon' => $rule['icon'] ?? null,
                'title' => ($row ? RoutePresenter::plain($row->tr('title')) : null) ?: __("collections.items.{$slug}.title"),
                'intro' => ($row ? RoutePresenter::plain($row->tr('description')) : null) ?: __("collections.items.{$slug}.intro"),
                'model' => $row,
            ];
        });

        $curated = $rows->reject(fn ($row, $slug) => $seasonal->has($slug))->map(fn (RouteCollection $row) => [
            'slug' => $row->slug,
            'type' => 'curated',
            'months' => [],
            'icon' => null,
            'title' => RoutePresenter::plain($row->tr('title')) ?: $row->slug,
            'intro' => (string) RoutePresenter::plain($row->tr('description')),
            'model' => $row,
        ]);

        return $seasonal->merge($curated);
    }

    public static function find(string $slug): ?array
    {
        return self::all()->get($slug);
    }

    /** Published routes of a collection, in collection order. */
    public static function routes(array $collection): Collection
    {
        return self::routesByIds(self::routeIds($collection));
    }

    /** Published routes with these ids, in the given order. */
    public static function routesByIds(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $routes = Route::query()->published()->with(['translations', 'thumbnail'])->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $routes->get($id))->filter()->values();
    }

    /** @return list<int> */
    public static function routeIds(array $collection): array
    {
        if ($collection['type'] === 'curated') {
            return DB::table('collection_route')->where('route_collection_id', $collection['model']->id)
                ->orderBy('position')->pluck('route_id')->map(fn ($id) => (int) $id)->all();
        }

        return self::seasonalIds()[$collection['slug']] ?? [];
    }

    /** Collections in season this month that have routes (all-year ones only fill up to $limit). */
    public static function inSeason(?int $month = null, int $limit = 3): Collection
    {
        $month ??= (int) now()->month;
        $withRoutes = self::all()->filter(fn ($c) => $c['type'] === 'seasonal' && self::routeIds($c) !== []);
        $seasonal = $withRoutes->filter(fn ($c) => in_array($month, $c['months'], true));
        $yearRound = $withRoutes->filter(fn ($c) => $c['months'] === []);

        return $seasonal->merge($yearRound)->take($limit);
    }

    /**
     * Homepage highlight: in-season collections as plain arrays (slug, title, icon, count),
     * cached per locale; flushed on route / collection saves (PerformanceServiceProvider).
     *
     * @return list<array{slug: string, title: string, icon: ?string, count: int}>
     */
    public static function homeSeason(): array
    {
        $month = (int) now()->month;
        $build = fn () => ['month' => $month, 'items' => self::inSeason($month)->map(fn (array $c) => [
            'slug' => $c['slug'], 'title' => $c['title'], 'icon' => $c['icon'], 'count' => count(self::routeIds($c)),
        ])->values()->all()];
        $cached = Cached::remember('collections.season', 900, $build, localized: true);
        if (($cached['month'] ?? null) !== $month) {
            Cached::forget('collections.season');
            $cached = Cached::remember('collections.season', 900, $build, localized: true);
        }

        return $cached['items'];
    }

    public static function isInSeason(array $collection, ?int $month = null): bool
    {
        return in_array($month ?? (int) now()->month, $collection['months'], true);
    }

    // ---- rule engine --------------------------------------------------------

    /**
     * Matching route ids per seasonal slug, newest first. Cached per content
     * version (latest route update + count); the TTL catches translation edits.
     *
     * @return array<string, list<int>>
     */
    public static function seasonalIds(): array
    {
        return once(fn () => self::computeSeasonalIds());
    }

    private static function computeSeasonalIds(): array
    {
        $rules = config('collections', []);
        $version = md5(json_encode([
            Route::query()->published()->max('updated_at'),
            Route::query()->published()->count(),
            DB::table('protected_area_route')->count(),
            $rules,
        ]));

        return Cache::remember("collections:seasonal:v1:{$version}", now()->addHour(), function () use ($rules) {
            $routes = Route::query()->published()->with(['translations', 'activities:id,slug'])
                ->orderByDesc('published_at')->orderByDesc('id')->get();
            $protected = DB::table('protected_area_route')->distinct()->pluck('route_id')->map(fn ($id) => (int) $id)->flip();

            $facts = $routes->map(fn (Route $route) => self::facts($route, $protected->has($route->id)));

            return collect($rules)->map(fn (array $rule) => $facts
                ->filter(fn ($f) => self::matches($f, $rule['rules'] ?? []))
                ->pluck('id')->values()->all())->all();
        });
    }

    /** What the rules look at, for one route. */
    public static function facts(Route $route, bool $inProtectedArea): array
    {
        $texts = [];
        foreach (self::TEXT_FIELDS as $field) {
            $texts[] = (string) $route->getAttribute($field);
            $texts[] = (string) $route->translationFor('en', $field);
        }

        return [
            'id' => (int) $route->id,
            'text' => self::normalize(strip_tags(implode(' ', $texts))),
            'season' => self::normalize(strip_tags($route->season.' '.$route->translationFor('en', 'season'))),
            'max_ele' => $route->gpx_max_ele ?? $route->max_altitude_m,
            'distance' => $route->distance_km,
            'ascent' => $route->ascent_m,
            'difficulty' => $route->difficulty,
            'activities' => $route->activities->pluck('slug')->all(),
            'protected' => $inProtectedArea,
        ];
    }

    public static function matches(array $facts, array $rules): bool
    {
        foreach ($rules as $criterion => $value) {
            $ok = match ($criterion) {
                'any' => collect($value)->contains(fn (array $group) => self::matches($facts, $group)),
                'keywords' => self::hits($facts['text'], $value) >= max(1, (int) ($rules['min_hits'] ?? 1)),
                'season_keywords' => self::contains($facts['season'], $value),
                'season_allows' => trim($facts['season']) === '' || self::contains($facts['season'], $value),
                'exclude_keywords' => ! self::contains($facts['text'], $value),
                'min_ele' => $facts['max_ele'] !== null && $facts['max_ele'] >= $value,
                'max_ele' => $facts['max_ele'] !== null && $facts['max_ele'] <= $value,
                'min_distance' => $facts['distance'] !== null && $facts['distance'] >= $value,
                'max_distance' => $facts['distance'] !== null && $facts['distance'] <= $value,
                'max_ascent' => $facts['ascent'] === null || $facts['ascent'] <= $value,
                'difficulty' => in_array($facts['difficulty'], (array) $value, true),
                'activities' => (bool) array_intersect($facts['activities'], (array) $value),
                'protected_area' => $facts['protected'] === (bool) $value,
                default => true,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** Any stem at the start of a word. */
    private static function contains(string $text, array $stems): bool
    {
        return self::hits($text, $stems) > 0;
    }

    /** How many times the stems start a word (all stems together). */
    private static function hits(string $text, array $stems): int
    {
        $count = 0;
        foreach ($stems as $stem) {
            $stem = self::normalize($stem);
            if ($stem !== '') {
                $count += preg_match_all('/(?<![\p{L}\p{N}])'.preg_quote($stem, '/').'/u', $text);
            }
        }

        return $count;
    }

    /** Lowercase, without accents/diacritics, final sigma folded. */
    public static function normalize(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D) ?: mb_strtolower($text);
        $text = preg_replace('/\p{Mn}+/u', '', $text);

        return str_replace('ς', 'σ', preg_replace('/\s+/u', ' ', $text));
    }
}
