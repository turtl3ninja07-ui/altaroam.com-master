<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\Outing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Together / Live outings: view and change status. */
class OutingResource extends ModerationResource
{
    public static string $model = Outing::class;

    public static string $slug = 'outings';

    public static string $label = 'Εξορμήσεις';

    public static string $singular = 'Εξόρμηση';

    protected string $statusColumn = 'status';

    public const STATUSES = ['open' => 'Ανοιχτή', 'full' => 'Πλήρης', 'in_progress' => 'Σε εξέλιξη', 'completed' => 'Ολοκληρώθηκε', 'cancelled' => 'Ακυρώθηκε'];

    public function query(): Builder
    {
        return Outing::query()->with('route', 'creator')->withCount('members', 'messages');
    }

    public function searchable(): array
    {
        return ['meeting_point', 'note', 'id'];
    }

    public function defaultSort(): array
    {
        return ['outing_date', 'desc'];
    }

    public function filters(): array
    {
        return ['status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES]];
    }

    public function actions(): array
    {
        return [];
    }

    public function canDelete(?Model $model = null): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'link' => true],
            ['key' => 'route.title', 'label' => 'Διαδρομή'],
            ['key' => 'creator.display_name', 'label' => 'Δημιουργός'],
            ['key' => 'outing_date', 'label' => 'Ημερομηνία', 'sortable' => true, 'value' => fn ($m) => $m->outing_date?->format('d/m/Y').' '.substr((string) $m->start_time, 0, 5)],
            ['key' => 'members_count', 'label' => 'Μέλη', 'value' => fn ($m) => $m->members_count.'/'.$m->slots],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
        ];
    }

    public function title(Model $model): string
    {
        return 'Εξόρμηση #'.$model->id.' · '.($model->route?->title ?? '');
    }

    public function fields(?Model $model): array
    {
        return [
            'Εξόρμηση' => [
                Field::make('r', 'Διαδρομή', 'readonly')->value(fn ($m) => $m?->route?->title)->half(),
                Field::make('c', 'Δημιουργός', 'readonly')->value(fn ($m) => $m?->creator?->display_name)->half(),
                Field::make('d', 'Ημερομηνία / ώρα', 'readonly')->value(fn ($m) => $m?->outing_date?->format('d/m/Y').' '.substr((string) $m?->start_time, 0, 5))->third(),
                Field::make('p', 'Ρυθμός', 'readonly')->value(fn ($m) => $m?->pace)->third(),
                Field::make('s', 'Θέσεις', 'readonly')->value(fn ($m) => ($m?->members_count ?? $m?->members()->count()).' / '.$m?->slots)->third(),
                Field::make('mp', 'Σημείο συνάντησης', 'readonly')->value(fn ($m) => $m?->meeting_point),
                Field::make('n', 'Σημείωση', 'readonly')->value(fn ($m) => $m?->note ?: '—'),
                Field::make('ret', 'Προγραμματισμένη επιστροφή', 'readonly')->value(fn ($m) => $m?->planned_return?->format('d/m/Y H:i') ?? '—')->half(),
                Field::make('msg', 'Μηνύματα', 'readonly')->value(fn ($m) => (string) ($m?->messages_count ?? $m?->messages()->count()))->half(),
                Field::make('status', 'Κατάσταση', 'select')->options(self::STATUSES)->required()->half(),
            ],
        ];
    }

    protected function touchRoute(Model $model): void {}
}
