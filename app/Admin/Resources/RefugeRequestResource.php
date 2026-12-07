<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Refuge;
use App\Models\RefugeRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** "Request a stay" submissions from refuge pages (read, mark answered / archive, delete). */
class RefugeRequestResource extends Resource
{
    public static string $model = RefugeRequest::class;

    public static string $slug = 'refuge-requests';

    public static string $label = 'Αιτήματα διαμονής';

    public static string $singular = 'Αίτημα διαμονής';

    public const STATUSES = ['new' => 'Νέο', 'answered' => 'Απαντήθηκε', 'archived' => 'Αρχειοθετήθηκε'];

    public function query(): Builder
    {
        return RefugeRequest::query()->with('refuge');
    }

    public function searchable(): array
    {
        return ['name', 'email', 'phone', 'message', 'id'];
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
            'refuge_id' => ['label' => 'Καταφύγιο', 'options' => Refuge::orderBy('title')->whereIn('id', RefugeRequest::query()->select('refuge_id'))->pluck('title', 'id')->all()],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Όνομα', 'sortable' => true, 'link' => true],
            ['key' => 'refuge.title', 'label' => 'Καταφύγιο'],
            ['key' => 'arrival_date', 'label' => 'Άφιξη', 'sortable' => true, 'value' => fn ($m) => $m->arrival_date->format('d/m/Y').' · '.$m->nights.' ν. · '.$m->people.' άτ.'],
            ['key' => 'notified_email', 'label' => 'Στάλθηκε σε'],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true, 'value' => fn ($m) => $m->created_at?->format('d/m/Y H:i')],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge(match ($m->status) {
                'new' => 'pending', 'answered' => 'resolved', default => 'dismissed'
            })],
        ];
    }

    public function actions(): array
    {
        return [
            'answered' => [
                'label' => '✓ Απαντήθηκε', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (Model $m) => $m->status !== 'answered',
                'apply' => function (Model $m) {
                    $m->update(['status' => 'answered', 'answered_at' => now(), 'answered_by' => auth()->id()]);

                    return 'Σημειώθηκε ως απαντημένο.';
                },
            ],
            'archive' => [
                'label' => 'Αρχειοθέτηση', 'inline' => true,
                'when' => fn (Model $m) => $m->status !== 'archived',
                'apply' => function (Model $m) {
                    $m->update(['status' => 'archived']);

                    return 'Αρχειοθετήθηκε.';
                },
            ],
        ];
    }

    public function title(Model $model): string
    {
        return 'Αίτημα · '.$model->name.' · '.($model->refuge?->title ?? '');
    }

    public function fields(?Model $model): array
    {
        return [
            'Αίτημα' => [
                Field::make('r', 'Καταφύγιο', 'readonly')->value(fn ($m) => $m?->refuge?->title)->half(),
                Field::make('d', 'Ημερομηνίες', 'readonly')->value(fn ($m) => $m ? $m->arrival_date->format('d/m/Y').' → '.$m->departureDate()->format('d/m/Y').' ('.$m->nights.' νύχτες, '.$m->people.' άτομα)' : null)->half(),
                Field::make('n', 'Όνομα', 'readonly')->value(fn ($m) => $m?->name)->third(),
                Field::make('e', 'Email', 'view')->view('admin.partials.mailto', ['email' => $model?->email, 'subject' => $model?->refuge?->title])->third(),
                Field::make('p', 'Τηλέφωνο', 'readonly')->value(fn ($m) => $m?->phone ?: '—')->third(),
                Field::make('to', 'Στάλθηκε σε', 'readonly')->value(fn ($m) => $m?->notified_email ?: '— (κανένα email)')->half(),
                Field::make('c', 'Υποβλήθηκε', 'readonly')->value(fn ($m) => $m?->created_at?->format('d/m/Y H:i').' · '.strtoupper((string) $m?->locale).($m?->ip ? ' · IP '.$m->ip : ''))->half(),
                Field::make('message', 'Μήνυμα', 'view')->view('admin.partials.message-body', ['body' => $model?->message ?: '—']),
                Field::make('status', 'Κατάσταση', 'select')->options(self::STATUSES)->required()->half(),
            ],
        ];
    }
}
