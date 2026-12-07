<?php

namespace App\Support\Discovery;

use App\Models\Route;
use App\Support\Community\Ratings;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filters of the routes archive (/diadromes/) and the app API route list:
 * free text, region slug, difficulty, distance / duration buckets and sort.
 * The query carries the rating aggregates (rating_avg / rating_count) for the cards.
 */
final class RouteSearch
{
    /** Legacy difficulty filter values were the Greek labels (ACF select values). */
    public const DIFFICULTY_ALIASES = ['Εύκολο' => 'easy', 'Μεσαίο' => 'moderate', 'Δύσκολο' => 'hard'];

    public const DIFFICULTIES = ['easy', 'moderate', 'hard'];

    public const DISTANCES = ['0-5', '5-10', '10-999'];

    public const DURATIONS = ['0-2', '2-5', '5-999'];

    public const SORTS = ['distance_asc', 'distance_desc', 'duration_asc', 'duration_desc', 'rating_desc'];

    /**
     * Normalised filters; unknown values become ''.
     *
     * @return array{search: string, region: string, difficulty: string, distance: string, duration: string, sort: string}
     */
    public static function filters(array $input): array
    {
        $difficulty = trim((string) ($input['difficulty'] ?? ''));
        $difficulty = self::DIFFICULTY_ALIASES[$difficulty] ?? $difficulty;
        $pick = fn (string $key, array $allowed) => in_array($value = (string) ($input[$key] ?? ''), $allowed, true) ? $value : '';

        return [
            'search' => mb_substr(trim((string) ($input['search'] ?? '')), 0, 100),
            'region' => mb_substr(trim(rawurldecode((string) ($input['region'] ?? ''))), 0, 200),
            'difficulty' => in_array($difficulty, self::DIFFICULTIES, true) ? $difficulty : '',
            'distance' => $pick('distance', self::DISTANCES),
            'duration' => $pick('duration', self::DURATIONS),
            'sort' => $pick('sort', self::SORTS),
        ];
    }

    /** Published routes matching the filters, ordered (newest first unless sorted). */
    public static function query(array $filters, ?Builder $base = null): Builder
    {
        $query = Ratings::withAggregates($base ?? Route::query()->published()->with(['translations', 'thumbnail']));

        if ($filters['search'] !== '') {
            $like = '%'.addcslashes($filters['search'], '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->where('title', 'like', $like)
                ->orWhere('overview', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhere('excerpt', 'like', $like)
                ->orWhereHas('translations', fn (Builder $t) => $t->whereIn('field', ['title', 'overview', 'description'])->where('value', 'like', $like)));
        }
        if ($filters['region'] !== '') {
            $query->whereHas('regions', fn (Builder $q) => $q->where('slug', $filters['region']));
        }
        if ($filters['difficulty'] !== '') {
            $query->where('difficulty', $filters['difficulty']);
        }
        if ($filters['distance'] !== '') {
            [$min, $max] = array_map('floatval', explode('-', $filters['distance']));
            $query->whereBetween('distance_km', [$min, $max]);
        }
        if ($filters['duration'] !== '') {
            [$min, $max] = array_map('intval', explode('-', $filters['duration']));
            $query->whereBetween('duration_minutes', [$min * 60, $max * 60]);
        }

        if ($filters['sort'] === 'rating_desc') {
            Ratings::orderByBest($query);
        } elseif ($filters['sort'] !== '') {
            [$field, $direction] = explode('_', $filters['sort']);
            $column = $field === 'distance' ? 'distance_km' : 'duration_minutes';
            $query->orderByRaw("{$column} is null")->orderBy($column, $direction);
        }

        return $query->orderByDesc('published_at')->orderByDesc('id');
    }
}
