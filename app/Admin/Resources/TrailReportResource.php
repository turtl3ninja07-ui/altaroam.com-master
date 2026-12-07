<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\TrailReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class TrailReportResource extends ModerationResource
{
    public static string $model = TrailReport::class;

    public static string $slug = 'trail-reports';

    public static string $label = 'Αναφορές μονοπατιών';

    public static string $singular = 'Αναφορά μονοπατιού';

    public const MAINTENANCE = ['open' => 'Ανοιχτό', 'acknowledged' => 'Το είδαμε', 'resolved' => 'Επιλύθηκε'];

    public const SEVERITY = ['info' => 'Πληροφορία', 'caution' => 'Προσοχή', 'serious' => 'Σοβαρό'];

    public function searchable(): array
    {
        return ['comment', 'id'];
    }

    public function filters(): array
    {
        return parent::filters() + [
            'maintenance_status' => ['label' => 'Συντήρηση', 'options' => self::MAINTENANCE],
            'severity' => ['label' => 'Σοβαρότητα', 'options' => self::SEVERITY],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'link' => true],
            ['key' => 'route_id', 'label' => 'Διαδρομή', 'value' => fn ($m) => $this->routeTitle($m->route_id)],
            ['key' => 'categories', 'label' => 'Κατηγορίες', 'value' => fn ($m) => implode(', ', (array) $m->categories)],
            ['key' => 'comment', 'label' => 'Σχόλιο', 'class' => 'max-w-xs truncate', 'value' => fn ($m) => \Str::limit($m->comment, 80)],
            ['key' => 'severity', 'label' => 'Σοβαρότητα', 'sortable' => true],
            ['key' => 'maintenance_status', 'label' => 'Συντήρηση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->maintenance_status)],
            ['key' => 'moderation_status', 'label' => 'Έλεγχος', 'sortable' => true, 'value' => fn ($m) => static::badge($m->moderation_status)],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true],
        ];
    }

    public function title(Model $model): string
    {
        return 'Αναφορά #'.$model->id.' · '.$this->routeTitle($model->route_id);
    }

    public function fields(?Model $model): array
    {
        return [
            'Αναφορά' => [
                Field::make('route', 'Διαδρομή', 'readonly')->value(fn ($m) => $this->routeTitle($m?->route_id))->half(),
                Field::make('user', 'Χρήστης', 'readonly')->value(fn ($m) => $this->userName($m?->user_id))->half(),
                Field::make('cats', 'Κατηγορίες', 'readonly')->value(fn ($m) => implode(', ', (array) $m?->categories) ?: '—'),
                Field::make('ratings', 'Αξιολογήσεις', 'readonly')->value(fn ($m) => "Μονοπάτι: {$m?->trail_rating} · Σήμανση: {$m?->marking_rating} · Νερό: {$m?->water_status}"),
                Field::make('coords', 'Θέση', 'readonly')->value(fn ($m) => $m?->latitude ? "{$m->latitude}, {$m->longitude}" : '—'),
                Field::make('photo', 'Φωτογραφία', 'view')->view('admin.partials.media-preview', ['mediaId' => $model?->photo_media_id]),
                Field::make('comment', 'Σχόλιο', 'textarea')->rules(['max:1000']),
            ],
            'Διαχείριση' => [
                $this->statusField(),
                Field::make('severity', 'Σοβαρότητα', 'select')->options(self::SEVERITY)->half(),
                Field::make('maintenance_status', 'Κατάσταση συντήρησης', 'select')->options(self::MAINTENANCE)->half(),
                Field::make('resolved', 'Επιλύθηκε', 'readonly')->value(fn ($m) => $m?->resolved_at?->format('d/m/Y H:i') ?? '—')->half(),
            ],
        ];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->comment ??= '';
        if ($model->maintenance_status === 'resolved' && ! $model->resolved_at) {
            $model->resolved_at = now();
        } elseif ($model->maintenance_status !== 'resolved') {
            $model->resolved_at = null;
        }
    }
}
