<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Support\Events\Registrations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Event sign-ups: confirm from the waitlist, cancel (frees the spot and promotes the waitlist), delete. */
class EventRegistrationResource extends Resource
{
    public static string $model = EventRegistration::class;

    public static string $slug = 'event-registrations';

    public static string $label = 'Εγγραφές εκδηλώσεων';

    public static string $singular = 'Εγγραφή';

    public const STATUSES = ['confirmed' => 'Επιβεβαιωμένη', 'waitlist' => 'Αναμονή', 'cancelled' => 'Ακυρώθηκε'];

    public function query(): Builder
    {
        return EventRegistration::query()->with('event');
    }

    public function searchable(): array
    {
        return ['name', 'email', 'phone', 'id'];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function canCreate(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES],
            'event_id' => ['label' => 'Εκδήλωση', 'options' => Event::orderByDesc('starts_at')->limit(200)->pluck('title', 'id')->all()],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Όνομα', 'sortable' => true, 'link' => true],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'event.title', 'label' => 'Εκδήλωση'],
            ['key' => 'spots', 'label' => 'Θέσεις'],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true, 'value' => fn ($m) => $m->created_at?->format('d/m/Y H:i')],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge(match ($m->status) {
                'confirmed' => 'approved', 'waitlist' => 'pending', default => 'dismissed'
            })],
        ];
    }

    public function actions(): array
    {
        return [
            'confirm' => [
                'label' => '✓ Επιβεβαίωση', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (Model $m) => $m->status !== 'confirmed',
                'apply' => function (Model $m) {
                    $m->update(['status' => 'confirmed']);
                    Registrations::mail($m, 'promoted');

                    return 'Επιβεβαιώθηκε (στάλθηκε email).';
                },
            ],
            'cancel' => [
                'label' => '✕ Ακύρωση', 'inline' => true, 'style' => 'text-red-700',
                'when' => fn (Model $m) => $m->status !== 'cancelled',
                'apply' => function (Model $m) {
                    Registrations::cancel($m);

                    return 'Ακυρώθηκε· η λίστα αναμονής ενημερώθηκε.';
                },
            ],
        ];
    }

    public function title(Model $model): string
    {
        return $model->name.' · '.($model->event?->title ?? '');
    }

    public function fields(?Model $model): array
    {
        return [
            'Εγγραφή' => [
                Field::make('ev', 'Εκδήλωση', 'readonly')->value(fn ($m) => $m?->event?->title)->half(),
                Field::make('st', 'Κατάσταση', 'readonly')->value(fn ($m) => self::STATUSES[$m?->status] ?? '—')->half(),
                Field::make('n', 'Όνομα', 'readonly')->value(fn ($m) => $m?->name)->third(),
                Field::make('e', 'Email', 'view')->view('admin.partials.mailto', ['email' => $model?->email, 'subject' => $model?->event?->title])->third(),
                Field::make('p', 'Τηλέφωνο', 'readonly')->value(fn ($m) => $m?->phone ?: '—')->third(),
                Field::make('s', 'Θέσεις', 'readonly')->value(fn ($m) => (string) $m?->spots)->third(),
                Field::make('c', 'Εγγραφή', 'readonly')->value(fn ($m) => $m?->created_at?->format('d/m/Y H:i').' · '.strtoupper((string) $m?->locale))->third(),
                Field::make('r', 'Υπενθύμιση', 'readonly')->value(fn ($m) => $m?->reminder_sent_at?->format('d/m/Y H:i') ?? '—')->third(),
            ],
        ];
    }
}
