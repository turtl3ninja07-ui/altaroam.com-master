<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\Route;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Database\Eloquent\Model;

class WaterReportResource extends ModerationResource
{
    public static string $model = WaterReport::class;

    public static string $slug = 'water-reports';

    public static string $label = 'Αναφορές νερού';

    public static string $singular = 'Αναφορά νερού';

    public const STATUSES = ['flowing' => 'Τρέχει', 'low' => 'Λίγο', 'dry' => 'Ξερό', 'unknown' => 'Άγνωστο'];

    public function searchable(): array
    {
        return ['comment', 'id'];
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'link' => true],
            ['key' => 'water_point_id', 'label' => 'Σημείο', 'value' => fn ($m) => $this->point($m)?->title ?? '#'.$m->water_point_id],
            ['key' => 'status', 'label' => 'Νερό', 'sortable' => true],
            ['key' => 'comment', 'label' => 'Σχόλιο', 'value' => fn ($m) => \Str::limit($m->comment, 80)],
            ['key' => 'moderation_status', 'label' => 'Έλεγχος', 'sortable' => true, 'value' => fn ($m) => static::badge($m->moderation_status)],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Αναφορά' => [
                Field::make('point', 'Σημείο νερού', 'readonly')->value(fn ($m) => ($p = $this->point($m)) ? $p->title.' · '.$this->routeTitle($p->route_id) : '—'),
                Field::make('user', 'Χρήστης', 'readonly')->value(fn ($m) => $this->userName($m?->user_id))->half(),
                Field::make('status', 'Κατάσταση νερού')->required()->half()->rules(['max:20']),
                Field::make('comment', 'Σχόλιο', 'textarea'),
                $this->statusField(),
            ],
        ];
    }

    protected function touchRoute(Model $model): void
    {
        if ($point = $this->point($model)) {
            Route::whereKey($point->route_id)->first()?->touch();
        }
    }

    private function point(?Model $model): ?WaterPoint
    {
        return $model ? WaterPoint::find($model->water_point_id) : null;
    }
}
