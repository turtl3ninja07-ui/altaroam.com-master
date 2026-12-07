<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Route;
use App\Models\RouteCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Route collections (/collections/{slug}, also served to the PWA). Hand-picked
 * ones list their routes; a row with the slug of a seasonal rule
 * (config/collections.php) only overrides that collection's title, text and image.
 */
class RouteCollectionResource extends Resource
{
    public static string $model = RouteCollection::class;

    public static string $slug = 'route-collections';

    public static string $label = 'Συλλογές διαδρομών';

    public static string $singular = 'Συλλογή διαδρομών';

    public function query(): Builder
    {
        return static::$model::query()->with('translations')->withCount('routes');
    }

    public function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    public function searchable(): array
    {
        return ['title', 'slug'];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'slug', 'label' => 'Slug', 'sortable' => true, 'class' => 'text-zinc-500'],
            ['key' => 'kind', 'label' => 'Είδος', 'value' => fn ($m) => array_key_exists($m->slug, config('collections', [])) ? 'Εποχική (αυτόματη)' : 'Επιλεγμένες διαδρομές'],
            ['key' => 'routes_count', 'label' => 'Διαδρομές'],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
        ];
    }

    public function fields(?Model $model): array
    {
        $seasonal = implode(', ', array_keys(config('collections', [])));

        return [
            'Συλλογή' => [
                Field::make('title', 'Τίτλος')->required()->translatable()->half(),
                Field::make('slug', 'Slug')->half()->help("Κενό = αυτόματο. Με slug εποχικής συλλογής ({$seasonal}) η εγγραφή αλλάζει μόνο τίτλο, κείμενο και εικόνα της· οι διαδρομές της προκύπτουν από τους κανόνες του config/collections.php."),
                Field::make('description', 'Περιγραφή', 'textarea')->rows(4)->translatable(),
                Field::make('thumbnail_media_id', 'Εικόνα', 'media'),
                Field::make('status', 'Κατάσταση', 'select')->options(static::statusOptions())->required()->third(),
                Field::make('sort', 'Σειρά', 'number')->third(),
                Field::make('type', 'Τύπος (PWA)')->third()->help('Ελεύθερο κείμενο που στέλνεται στην εφαρμογή.'),
            ],
            'Διαδρομές' => [
                Field::make('routes', 'Διαδρομές της συλλογής', 'checkboxes')->relation('routes')
                    ->options(Route::query()->published()->orderBy('title')->pluck('title', 'id')->all()),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['slug' => ['nullable', 'string', 'max:200', 'alpha_dash', Rule::unique('route_collections', 'slug')->ignore($model?->getKey())]];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->sort = (int) ($data['sort'] ?? 0);
    }

    public function publicUrl(Model $model): ?string
    {
        return $model->slug ? lroute('collections.show', ['slug' => $model->slug], 'el') : null;
    }
}
