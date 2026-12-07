<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Model;

/** Contact form inbox (read + delete). */
class ContactMessageResource extends Resource
{
    public static string $model = ContactMessage::class;

    public static string $slug = 'contact-messages';

    public static string $label = 'Μηνύματα επικοινωνίας';

    public static string $singular = 'Μήνυμα';

    public function searchable(): array
    {
        return ['name', 'email', 'subject', 'message'];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function canCreate(): bool
    {
        return false;
    }

    public function canEdit(?Model $model = null): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Όνομα', 'sortable' => true, 'link' => true],
            ['key' => 'email', 'label' => 'Email', 'sortable' => true],
            ['key' => 'subject', 'label' => 'Θέμα'],
            ['key' => 'message', 'label' => 'Μήνυμα', 'value' => fn ($m) => \Str::limit($m->message, 80)],
            ['key' => 'created_at', 'label' => 'Ημ/νία', 'sortable' => true],
        ];
    }

    public function title(Model $model): string
    {
        return ($model->subject ?: 'Μήνυμα').' · '.$model->name;
    }

    public function fields(?Model $model): array
    {
        return [
            'Μήνυμα' => [
                Field::make('n', 'Από', 'readonly')->value(fn ($m) => $m?->name)->half(),
                Field::make('e', 'Email', 'view')->view('admin.partials.mailto', ['email' => $model?->email, 'subject' => $model?->subject])->half(),
                Field::make('s', 'Θέμα', 'readonly')->value(fn ($m) => $m?->subject ?: '—')->half(),
                Field::make('d', 'Ημ/νία', 'readonly')->value(fn ($m) => $m?->created_at?->format('d/m/Y H:i').($m?->ip ? ' · IP '.$m->ip : ''))->half(),
                Field::make('message', 'Κείμενο', 'view')->view('admin.partials.message-body', ['body' => $model?->message]),
            ],
        ];
    }
}
