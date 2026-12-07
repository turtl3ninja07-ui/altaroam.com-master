<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\UserReport;
use Illuminate\Database\Eloquent\Model;

/** Together safety reports (user → user). */
class UserReportResource extends ModerationResource
{
    public static string $model = UserReport::class;

    public static string $slug = 'user-reports';

    public static string $label = 'Αναφορές χρηστών';

    public static string $singular = 'Αναφορά χρήστη';

    protected string $statusColumn = 'status';

    public const STATUSES = ['open' => 'Ανοιχτή', 'reviewed' => 'Εξετάστηκε', 'dismissed' => 'Απορρίφθηκε', 'actioned' => 'Έγινε ενέργεια'];

    public function searchable(): array
    {
        return ['reason', 'id'];
    }

    public function filters(): array
    {
        return ['status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES]];
    }

    public function actions(): array
    {
        return collect(['reviewed' => 'Εξετάστηκε', 'dismissed' => 'Απόρριψη', 'actioned' => 'Έγινε ενέργεια'])->mapWithKeys(fn ($label, $status) => [$status => [
            'label' => $label, 'inline' => $status !== 'reviewed',
            'when' => fn (Model $m) => $m->status !== $status,
            'apply' => function (Model $m) use ($status) {
                $m->update(['status' => $status]);

                return 'Η κατάσταση ενημερώθηκε.';
            },
        ]])->all();
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'link' => true],
            ['key' => 'reporter_id', 'label' => 'Από', 'value' => fn ($m) => $this->userName($m->reporter_id)],
            ['key' => 'reported_id', 'label' => 'Για', 'value' => fn ($m) => $this->userName($m->reported_id)],
            ['key' => 'reason', 'label' => 'Λόγος', 'value' => fn ($m) => \Str::limit($m->reason, 90)],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Αναφορά' => [
                Field::make('a', 'Από', 'readonly')->value(fn ($m) => $this->userName($m?->reporter_id))->half(),
                Field::make('b', 'Για τον χρήστη', 'readonly')->value(fn ($m) => $this->userName($m?->reported_id))->half(),
                Field::make('o', 'Εξόρμηση', 'readonly')->value(fn ($m) => $m?->outing_id ? '#'.$m->outing_id : '—')->half(),
                Field::make('t', 'Ημ/νία', 'readonly')->value(fn ($m) => $m?->created_at?->format('d/m/Y H:i'))->half(),
                Field::make('r', 'Λόγος', 'readonly')->value(fn ($m) => $m?->reason),
                Field::make('status', 'Κατάσταση', 'select')->options(self::STATUSES)->required()->half(),
            ],
        ];
    }

    protected function touchRoute(Model $model): void {}
}
