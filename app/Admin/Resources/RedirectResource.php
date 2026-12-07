<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Redirect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RedirectResource extends Resource
{
    public static string $model = Redirect::class;

    public static string $slug = 'redirects';

    public static string $label = 'Redirects';

    public static string $singular = 'Redirect';

    public int $perPage = 50;

    public function searchable(): array
    {
        return ['from_path', 'to_path'];
    }

    public function filters(): array
    {
        return ['status' => ['label' => 'HTTP', 'options' => [301 => '301', 302 => '302', 307 => '307', 308 => '308', 410 => '410']]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'from_path', 'label' => 'Από', 'sortable' => true, 'link' => true, 'class' => 'font-mono text-xs'],
            ['key' => 'to_path', 'label' => 'Προς', 'sortable' => true, 'class' => 'font-mono text-xs'],
            ['key' => 'status', 'label' => 'HTTP', 'sortable' => true],
        ];
    }

    public function title(Model $model): string
    {
        return (string) $model->from_path;
    }

    public function fields(?Model $model): array
    {
        return [
            'Redirect' => [
                Field::make('from_path', 'Από (path)')->required()->placeholder('/old-page/')->help('Σχετικό path, ξεκινά με /. Χωρίς domain.'),
                Field::make('to_path', 'Προς')->required()->placeholder('/new-page/ ή https://…')->rules(['max:500']),
                Field::make('status', 'HTTP status', 'select')->options([301 => '301 Μόνιμο', 302 => '302 Προσωρινό', 307 => '307', 308 => '308', 410 => '410 Gone'])->required()->third(),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['from_path' => ['required', 'string', 'max:500', 'starts_with:/', 'different:to_path', Rule::unique('redirects', 'from_path')->ignore($model?->getKey())]];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->status = (int) $data['status'];
    }
}
