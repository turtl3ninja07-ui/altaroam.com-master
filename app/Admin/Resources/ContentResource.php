<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/** Shared bits for the public content types (slug + status + SEO + public link). */
abstract class ContentResource extends Resource
{
    /** Public route name (routes.show, refuges.show, …) and its parameter name. */
    protected string $publicRoute = '';

    protected string $publicParam = '';

    public function publicUrl(Model $model): ?string
    {
        if (! $this->publicRoute || ! Route::has($this->publicRoute) || blank($model->slug)) {
            return null;
        }

        return route($this->publicRoute, [$this->publicParam => $model->slug]);
    }

    public function slugField(): Field
    {
        return Field::make('slug', 'Slug (URL)')->half()->help('Κενό = αυτόματο greeklish από τον τίτλο. Μην το αλλάζεις σε δημοσιευμένο περιεχόμενο.');
    }

    public function statusField(?array $options = null): Field
    {
        return Field::make('status', 'Κατάσταση', 'select')->options($options ?? static::statusOptions())->required()->half();
    }

    public function seoFields(): array
    {
        return [
            Field::make('seo_title', 'SEO τίτλος')->translatable(),
            Field::make('seo_description', 'SEO περιγραφή')->translatable()->rules(['max:255']),
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['slug' => ['nullable', 'string', 'max:200', 'alpha_dash', Rule::unique((new static::$model)->getTable(), 'slug')->ignore($model?->getKey())]];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        if ($this->hasColumn($model, 'published_at') && $model->status === 'published' && ! $model->published_at) {
            $model->published_at = now();
        }
    }

    public function afterSave(Model $model, Request $request): void
    {
        parent::afterSave($model, $request);
        // Child rows / translations don't fire the model's saved event: touch so
        // listeners (mobile snapshot, caches) see the change.
        $model->touch();
    }

    public function filters(): array
    {
        return ['status' => ['label' => 'Κατάσταση', 'options' => static::statusOptions()]];
    }

    public function details(Model $model): array
    {
        return array_filter([
            'ID' => $model->getKey(),
            'Δημιουργία' => $model->created_at?->format('d/m/Y H:i'),
            'Ενημέρωση' => $model->updated_at?->format('d/m/Y H:i'),
            'Δημοσίευση' => $model->published_at?->format('d/m/Y H:i'),
        ]);
    }
}
