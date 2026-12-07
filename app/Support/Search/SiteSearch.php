<?php

namespace App\Support\Search;

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Site search over published routes, refuges, guides, actions and EcoSystem
 * organisations, matched on title/text (Greek columns and their translations).
 * The web search page pages through all of them newest first; the app API groups them.
 */
final class SiteSearch
{
    /** type => [model, searchable columns, date column, image relation] */
    public const SOURCES = [
        'route' => [Route::class, ['title', 'excerpt', 'overview', 'description', 'location'], 'published_at', 'thumbnail'],
        'guide' => [Guide::class, ['title', 'excerpt', 'subtitle', 'body'], 'published_at', 'thumbnail'],
        'action' => [Action::class, ['title', 'excerpt', 'subtitle', 'location', 'intro'], 'published_at', 'thumbnail'],
        'refuge' => [Refuge::class, ['title', 'mountain', 'location', 'region_name'], 'created_at', null],
        'organization' => [Organization::class, ['title', 'subtitle', 'mission', 'location'], 'created_at', 'logo'],
    ];

    /** Published rows of one type whose columns (or translations) contain $q. */
    public static function matching(string $type, string $q): Builder
    {
        [$model, $columns] = self::SOURCES[$type];
        $like = '%'.addcslashes($q, '\\%_').'%';

        return $model::query()
            ->where('status', 'published')
            ->where(function (Builder $w) use ($columns, $like) {
                foreach ($columns as $column) {
                    $w->orWhere($column, 'like', $like);
                }
                $w->orWhereHas('translations', fn (Builder $t) => $t->whereIn('field', $columns)->where('value', 'like', $like));
            });
    }

    /** All types together, newest first; items are ['type', 'model', 'image' (relation name)]. */
    public static function paginate(string $q, int $page, int $perPage): LengthAwarePaginator
    {
        $union = null;
        foreach (self::SOURCES as $type => [, , $dateColumn]) {
            $query = self::matching($type, $q)->toBase()
                ->select([DB::raw("'{$type}' as type"), 'id', DB::raw("{$dateColumn} as sort_date")]);

            $union = $union ? $union->unionAll($query) : $query;
        }

        $results = DB::query()->fromSub($union, 'hits')
            ->orderByDesc('sort_date')->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', max(1, $page));

        return $results->setCollection(self::hydrate($results->getCollection()));
    }

    /**
     * Up to $limit newest models per type, plus the total per type.
     *
     * @return array<string, array{total: int, items: Collection}>
     */
    public static function grouped(string $q, int $limit): array
    {
        $groups = [];
        foreach (self::SOURCES as $type => [, , $dateColumn, $image]) {
            $query = self::matching($type, $q);
            $groups[$type] = [
                'total' => (clone $query)->count(),
                'items' => $query->with(array_filter(['translations', $image]))
                    ->orderByDesc($dateColumn)->orderByDesc('id')->limit($limit)->get(),
            ];
        }

        return $groups;
    }

    /** Turn [type, id] rows back into models, keeping the paginated order. */
    private static function hydrate(Collection $rows): Collection
    {
        $models = $rows->groupBy('type')->map(function (Collection $group, string $type) {
            [$model, , , $image] = self::SOURCES[$type];

            return $model::with(array_filter(['translations', $image]))
                ->whereIn('id', $group->pluck('id'))->get()->keyBy('id');
        });

        return $rows->map(function ($row) use ($models) {
            $model = $models[$row->type][$row->id] ?? null;

            return $model ? ['type' => $row->type, 'model' => $model, 'image' => self::SOURCES[$row->type][3]] : null;
        })->filter()->values();
    }
}
