<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\Route;
use App\Models\WaterPoint;
use Illuminate\Database\Eloquent\Model;

class WaterPointResource extends ModerationResource
{
    public static string $model = WaterPoint::class;

    public static string $slug = 'water-points';

    public static string $label = 'Σημεία νερού';

    public static string $singular = 'Σημείο νερού';

    protected string $statusColumn = 'status';

    public function canCreate(): bool
    {
        return true;
    }

    public function searchable(): array
    {
        return ['title', 'notes'];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'route_id', 'label' => 'Διαδρομή', 'value' => fn ($m) => $this->routeTitle($m->route_id)],
            ['key' => 'point_type', 'label' => 'Τύπος', 'sortable' => true],
            ['key' => 'coords', 'label' => 'Θέση', 'class' => 'font-mono text-xs', 'value' => fn ($m) => $m->latitude ? round($m->latitude, 5).', '.round($m->longitude, 5) : '—'],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Σημείο νερού' => [
                Field::make('title', 'Τίτλος')->required(),
                Field::make('route_id', 'Διαδρομή', 'select')->options(Route::orderBy('title')->pluck('title', 'id')->all())->required()->half(),
                Field::make('point_type', 'Τύπος')->half()->placeholder('spring, fountain, …')->rules(['max:30']),
                Field::make('latitude', 'Lat', 'decimal')->rules(['between:-90,90'])->third(),
                Field::make('longitude', 'Lng', 'decimal')->rules(['between:-180,180'])->third(),
                Field::make('sort', 'Σειρά', 'number')->third(),
                Field::make('notes', 'Σημειώσεις', 'textarea'),
                $this->statusField(),
            ],
        ];
    }

    public function fill(Model $model, array $data, $request): void
    {
        parent::fill($model, $data, $request);
        $model->sort = (int) ($data['sort'] ?? 0);
    }
}
