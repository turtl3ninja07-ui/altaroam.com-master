<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\HikeLog;
use App\Models\HikeLogReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Hike logs: visible right away when public; a user report hides the log
 * (moderation_status = reported) until an editor restores or rejects it here.
 */
class HikeLogResource extends ModerationResource
{
    public static string $model = HikeLog::class;

    public static string $slug = 'hike-logs';

    public static string $label = 'Πεζοπορίες κοινότητας';

    public static string $singular = 'Πεζοπορία';

    public const STATUSES = ['published' => 'Ορατή', 'reported' => 'Αναφέρθηκε (κρυφή)', 'rejected' => 'Απορρίφθηκε'];

    public function query(): Builder
    {
        return HikeLog::query()->withCount('photos');
    }

    public function searchable(): array
    {
        return ['report', 'id'];
    }

    public function filters(): array
    {
        return [
            'moderation_status' => ['label' => 'Έλεγχος', 'options' => self::STATUSES],
            'is_public' => ['label' => 'Ορατότητα', 'options' => ['1' => 'Δημόσια', '0' => 'Ιδιωτική']],
        ];
    }

    public function actions(): array
    {
        return [
            'publish' => [
                'label' => '✓ Επαναφορά', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (Model $m) => $m->moderation_status !== 'published',
                'apply' => fn (Model $m) => $this->setStatus($m, 'published'),
            ],
            'reject' => [
                'label' => '✕ Απόρριψη', 'inline' => true, 'style' => 'text-red-700',
                'when' => fn (Model $m) => $m->moderation_status !== 'rejected',
                'apply' => fn (Model $m) => $this->setStatus($m, 'rejected'),
            ],
        ];
    }

    protected function setStatus(Model $model, string $status): string
    {
        $model->moderation_status = $status;
        $model->save();

        return $status === 'published' ? 'Η πεζοπορία είναι ξανά ορατή.' : 'Απορρίφθηκε.';
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'link' => true],
            ['key' => 'route_id', 'label' => 'Διαδρομή', 'value' => fn ($m) => $this->routeTitle($m->route_id)],
            ['key' => 'user_id', 'label' => 'Χρήστης', 'value' => fn ($m) => $this->userName($m->user_id)],
            ['key' => 'hiked_on', 'label' => 'Ημ/νία πεζοπορίας', 'sortable' => true, 'value' => fn ($m) => $m->hiked_on?->format('d/m/Y')],
            ['key' => 'report', 'label' => 'Κείμενο', 'class' => 'max-w-xs truncate', 'value' => fn ($m) => \Str::limit(strip_tags((string) $m->report), 80)],
            ['key' => 'photos_count', 'label' => 'Φωτ.'],
            ['key' => 'reports_count', 'label' => 'Αναφορές', 'sortable' => true],
            ['key' => 'is_public', 'label' => 'Δημόσια', 'value' => fn ($m) => $m->is_public ? 'Ναι' : 'Όχι'],
            ['key' => 'moderation_status', 'label' => 'Έλεγχος', 'sortable' => true, 'value' => fn ($m) => static::badge($m->moderation_status === 'reported' ? 'pending' : $m->moderation_status)],
        ];
    }

    public function title(Model $model): string
    {
        return 'Πεζοπορία #'.$model->id.' · '.$this->routeTitle($model->route_id);
    }

    public function publicUrl(Model $model): ?string
    {
        $route = $model->route;

        return $route && $route->status === 'published' && $model->isVisible() ? lroute('routes.show', $route).'#hike-'.$model->id : null;
    }

    public function fields(?Model $model): array
    {
        return [
            'Πεζοπορία' => [
                Field::make('route', 'Διαδρομή', 'readonly')->value(fn ($m) => $this->routeTitle($m?->route_id))->half(),
                Field::make('user', 'Χρήστης', 'readonly')->value(fn ($m) => $this->userName($m?->user_id))->half(),
                Field::make('date', 'Ημ/νία', 'readonly')->value(fn ($m) => $m?->hiked_on?->format('d/m/Y'))->half(),
                Field::make('visibility', 'Ορατότητα', 'readonly')->value(fn ($m) => $m?->is_public ? 'Δημόσια' : 'Ιδιωτική')->half(),
                Field::make('cond', 'Συνθήκες', 'readonly')->value(fn ($m) => implode(', ', array_map(fn ($c) => __("community.conditions.{$c}", [], 'el'), (array) $m?->conditions)) ?: '—'),
                Field::make('text', 'Κείμενο', 'readonly')->value(fn ($m) => trim(strip_tags((string) $m?->report)) ?: '—'),
                Field::make('photos', 'Φωτογραφίες', 'view')->view('admin.partials.hike-photos', ['log' => $model]),
            ],
            'Αναφορές χρηστών' => [
                Field::make('flags', 'Αναφορές', 'readonly')->value(fn ($m) => $m ? (HikeLogReport::where('hike_log_id', $m->id)->get()
                    ->map(fn ($r) => $this->userName($r->user_id).': '.($r->reason ?: '—'))->implode("\n") ?: '—') : '—'),
            ],
            'Διαχείριση' => [
                Field::make('moderation_status', 'Κατάσταση ελέγχου', 'select')->options(self::STATUSES)->required()->half(),
            ],
        ];
    }

    protected function touchRoute(Model $model): void {}
}
