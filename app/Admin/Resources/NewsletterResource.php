<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\NewsletterSubscriber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NewsletterResource extends Resource
{
    public static string $model = NewsletterSubscriber::class;

    public static string $slug = 'newsletter';

    public static string $label = 'Newsletter';

    public static string $singular = 'Συνδρομητής';

    public int $perPage = 50;

    public function searchable(): array
    {
        return ['email', 'source'];
    }

    public function defaultSort(): array
    {
        return ['subscribed_at', 'desc'];
    }

    public function filters(): array
    {
        return ['state' => ['label' => 'Κατάσταση', 'options' => ['active' => 'Ενεργοί', 'unsubscribed' => 'Διαγραμμένοι'],
            'apply' => fn ($q, $v) => $v === 'active' ? $q->whereNull('unsubscribed_at') : $q->whereNotNull('unsubscribed_at')]];
    }

    public function indexLinks(): array
    {
        return [['label' => '⬇ Export CSV', 'url' => route('admin.newsletter.export', request()->only('q', 'state'))]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'email', 'label' => 'Email', 'sortable' => true, 'link' => true],
            ['key' => 'source', 'label' => 'Πηγή', 'sortable' => true],
            ['key' => 'subscribed_at', 'label' => 'Εγγραφή', 'sortable' => true],
            ['key' => 'unsubscribed_at', 'label' => 'Διαγραφή', 'sortable' => true],
        ];
    }

    public function title(Model $model): string
    {
        return (string) $model->email;
    }

    public function fields(?Model $model): array
    {
        return [
            'Συνδρομητής' => [
                Field::make('email', 'Email', 'email')->required(),
                Field::make('source', 'Πηγή')->half()->rules(['max:50']),
                Field::make('unsubscribed', 'Έχει απεγγραφεί', 'checkbox')->virtual()->value(fn ($m) => (bool) $m?->unsubscribed_at)->half(),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['email' => ['required', 'email', 'max:191', Rule::unique('newsletter_subscribers', 'email')->ignore($model?->getKey())]];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->email = mb_strtolower(trim($model->email));
        $model->subscribed_at ??= now();
        $model->source ??= 'admin';
        $model->unsubscribed_at = $request->boolean('unsubscribed') ? ($model->unsubscribed_at ?? now()) : null;
    }
}
