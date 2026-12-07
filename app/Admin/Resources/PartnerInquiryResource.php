<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\PartnerInquiry;
use Illuminate\Database\Eloquent\Model;

/** "Become a partner" inquiries (read, mark contacted / archive, delete). */
class PartnerInquiryResource extends Resource
{
    public static string $model = PartnerInquiry::class;

    public static string $slug = 'partner-inquiries';

    public static string $label = 'Αιτήσεις συνεργατών';

    public static string $singular = 'Αίτηση συνεργάτη';

    public const STATUSES = ['new' => 'Νέα', 'contacted' => 'Επικοινωνήσαμε', 'archived' => 'Αρχειοθετήθηκε'];

    public function searchable(): array
    {
        return ['business_name', 'contact_name', 'email', 'area', 'message'];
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
        return ['status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'business_name', 'label' => 'Επιχείρηση', 'sortable' => true, 'link' => true],
            ['key' => 'contact_name', 'label' => 'Υπεύθυνος'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'category', 'label' => 'Κατηγορία', 'value' => fn ($m) => LocalPartnerResource::CATEGORIES[$m->category] ?? '—'],
            ['key' => 'area', 'label' => 'Περιοχή'],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true, 'value' => fn ($m) => $m->created_at?->format('d/m/Y H:i')],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge(match ($m->status) {
                'new' => 'pending', 'contacted' => 'resolved', default => 'dismissed'
            })],
        ];
    }

    public function actions(): array
    {
        return [
            'contacted' => [
                'label' => '✓ Επικοινωνήσαμε', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (Model $m) => $m->status !== 'contacted',
                'apply' => fn (Model $m) => tap('Ενημερώθηκε.', fn () => $m->update(['status' => 'contacted'])),
            ],
            'archive' => [
                'label' => 'Αρχειοθέτηση', 'inline' => true,
                'when' => fn (Model $m) => $m->status !== 'archived',
                'apply' => fn (Model $m) => tap('Αρχειοθετήθηκε.', fn () => $m->update(['status' => 'archived'])),
            ],
        ];
    }

    public function title(Model $model): string
    {
        return $model->business_name.' · '.$model->contact_name;
    }

    public function fields(?Model $model): array
    {
        return [
            'Αίτηση' => [
                Field::make('b', 'Επιχείρηση', 'readonly')->value(fn ($m) => $m?->business_name)->half(),
                Field::make('c', 'Υπεύθυνος', 'readonly')->value(fn ($m) => $m?->contact_name)->half(),
                Field::make('e', 'Email', 'view')->view('admin.partials.mailto', ['email' => $model?->email, 'subject' => 'AltaRoam Partners'])->third(),
                Field::make('p', 'Τηλέφωνο', 'readonly')->value(fn ($m) => $m?->phone ?: '—')->third(),
                Field::make('w', 'Website', 'readonly')->value(fn ($m) => $m?->website ?: '—')->third(),
                Field::make('k', 'Κατηγορία', 'readonly')->value(fn ($m) => LocalPartnerResource::CATEGORIES[$m?->category] ?? '—')->half(),
                Field::make('a', 'Περιοχή', 'readonly')->value(fn ($m) => $m?->area ?: '—')->half(),
                Field::make('message', 'Μήνυμα', 'view')->view('admin.partials.message-body', ['body' => $model?->message ?: '—']),
                Field::make('d', 'Υποβλήθηκε', 'readonly')->value(fn ($m) => $m?->created_at?->format('d/m/Y H:i').' · '.strtoupper((string) $m?->locale))->half(),
                Field::make('status', 'Κατάσταση', 'select')->options(self::STATUSES)->required()->half(),
            ],
        ];
    }
}
