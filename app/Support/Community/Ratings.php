<?php

namespace App\Support\Community;

use App\Models\HikeLog;
use App\Models\Route;
use App\Models\RouteRating;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Star ratings + perceived difficulty votes (route_ratings, one row per user and route). */
class Ratings
{
    /** AggregateRating goes into the route JSON-LD only from this many ratings on. */
    public const MIN_FOR_SCHEMA = 3;

    /**
     * @return array{avg: ?float, count: int, difficulty: array<string, int>, votes: int, top: ?string}
     */
    public static function summary(Route|int $route): array
    {
        $id = $route instanceof Route ? $route->id : $route;
        // One query per route and request (the route page and its JSON-LD both need it)
        $key = 'ar.rating_summary.'.$id;
        $attributes = request()->attributes;
        if ($attributes->has($key)) {
            return $attributes->get($key);
        }

        $row = RouteRating::where('route_id', $id)->selectRaw(self::AGGREGATE_SQL)->toBase()->first();
        $summary = self::fromRow($row);
        $attributes->set($key, $summary);

        return $summary;
    }

    /** Columns of one route's rating aggregate row (see fromRow()). */
    public const AGGREGATE_SQL = "avg(rating) as avg_rating, count(rating) as rating_count,
        sum(difficulty = 'easy') as d_easy, sum(difficulty = 'moderate') as d_moderate, sum(difficulty = 'hard') as d_hard";

    /** Stores a summary computed elsewhere (Hikes::routeStats) for the rest of the request. */
    public static function remember(int $routeId, array $summary): void
    {
        request()->attributes->set('ar.rating_summary.'.$routeId, $summary);
    }

    public static function fromRow(?object $row): array
    {
        $difficulty = [];
        foreach (RouteRating::DIFFICULTIES as $level) {
            $difficulty[$level] = (int) ($row->{"d_{$level}"} ?? 0);
        }
        $votes = array_sum($difficulty);
        $count = (int) ($row->rating_count ?? 0);

        return [
            'avg' => $count ? round((float) $row->avg_rating, 1) : null,
            'count' => $count,
            'difficulty' => $difficulty,
            'votes' => $votes,
            'top' => $votes ? array_search(max($difficulty), $difficulty, true) : null,
        ];
    }

    public static function forget(int $routeId): void
    {
        request()->attributes->remove('ar.rating_summary.'.$routeId);
    }

    /** Adds rating_avg / rating_count columns to a routes query (cards, "best rated" sort). */
    public static function withAggregates(Builder $query): Builder
    {
        if (empty($query->getQuery()->columns)) {
            $query->select('routes.*');
        }

        return $query->addSelect([
            'rating_avg' => RouteRating::selectRaw('avg(rating)')->whereColumn('route_ratings.route_id', 'routes.id'),
            'rating_count' => RouteRating::selectRaw('count(rating)')->whereColumn('route_ratings.route_id', 'routes.id'),
            // Most voted perceived difficulty (ties: the harder one)
            'voted_difficulty' => RouteRating::select('difficulty')->whereColumn('route_ratings.route_id', 'routes.id')
                ->whereNotNull('difficulty')->groupBy('difficulty')
                ->orderByRaw('count(*) desc')->orderByRaw("field(difficulty, 'hard', 'moderate', 'easy')")->limit(1),
        ]);
    }

    /** "Best rated": highest average first, more ratings break ties, unrated last. */
    public static function orderByBest(Builder $query): Builder
    {
        return $query->orderByRaw('rating_avg is null')->orderByDesc('rating_avg')->orderByDesc('rating_count');
    }

    /** Creates or updates the user's rating/vote; null values keep what was there. */
    public static function save(User $user, Route $route, ?int $rating, ?string $difficulty, ?HikeLog $log = null): ?RouteRating
    {
        if ($rating === null && $difficulty === null) {
            return null;
        }
        $existing = RouteRating::firstOrNew(['user_id' => $user->id, 'route_id' => $route->id]);
        if ($rating !== null) {
            $existing->rating = max(1, min(5, $rating));
        }
        if ($difficulty !== null && in_array($difficulty, RouteRating::DIFFICULTIES, true)) {
            $existing->difficulty = $difficulty;
        }
        if ($log) {
            $existing->hike_log_id = $log->id;
        }
        $existing->save();
        self::forget($route->id);

        return $existing;
    }

    /** schema.org AggregateRating, or null below MIN_FOR_SCHEMA ratings. */
    public static function schema(Route $route): ?array
    {
        $summary = self::summary($route);
        if ($summary['count'] < self::MIN_FOR_SCHEMA) {
            return null;
        }

        return [
            '@type' => 'AggregateRating',
            'ratingValue' => $summary['avg'],
            'ratingCount' => $summary['count'],
            'bestRating' => 5,
            'worstRating' => 1,
        ];
    }
}
