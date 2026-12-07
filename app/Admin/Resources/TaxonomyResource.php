<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Base for the flat term tables (name, slug, sort). */
abstract class TaxonomyResource extends Resource
{
    public int $perPage = 50;

    /** Whether the name has an English translation (model uses HasTranslations). */
    protected bool $translatableName = false;

    public function searchable(): array
    {
        return ['name', 'slug'];
    }

    public function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Όνομα', 'sortable' => true, 'link' => true],
            ['key' => 'slug', 'label' => 'Slug', 'sortable' => true, 'class' => 'text-zinc-500'],
            ['key' => 'sort', 'label' => 'Σειρά', 'sortable' => true],
            ['key' => 'usage', 'label' => 'Χρήση', 'value' => fn ($m) => $this->usage($m)],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Όρος' => [
                Field::make('name', 'Όνομα')->required()->translatable($this->translatableName)->half(),
                Field::make('slug', 'Slug')->half()->help('Κενό = αυτόματο από το όνομα (greeklish).'),
                Field::make('sort', 'Σειρά', 'number')->third(),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['slug' => ['nullable', 'string', 'max:200', 'alpha_dash', Rule::unique((new static::$model)->getTable(), 'slug')->ignore($model?->getKey())]];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->sort = (int) ($data['sort'] ?? 0);
    }

    public function title(Model $model): string
    {
        return (string) $model->name;
    }

    /** Count of attached content shown in the list. */
    protected function usage(Model $model): ?string
    {
        return null;
    }
}
