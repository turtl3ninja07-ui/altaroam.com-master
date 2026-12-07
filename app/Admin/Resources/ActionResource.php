<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Support\Gallery;
use App\Models\Action;
use App\Models\ActionCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Δράσεις (legacy draseis). */
class ActionResource extends ContentResource
{
    public static string $model = Action::class;

    public static string $slug = 'actions';

    public static string $label = 'Δράσεις';

    public static string $singular = 'Δράση';

    protected string $publicRoute = 'actions.show';

    protected string $publicParam = 'action';

    public const TYPES = ['upcoming' => 'Επερχόμενη', 'report' => 'Απολογισμός'];

    public function query(): Builder
    {
        return Action::query()->with('translations', 'categories', 'gallery');
    }

    public function searchable(): array
    {
        return ['title', 'location', 'slug'];
    }

    public function filters(): array
    {
        return parent::filters() + ['type' => ['label' => 'Τύπος', 'options' => self::TYPES]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'type', 'label' => 'Τύπος', 'sortable' => true, 'value' => fn ($m) => self::TYPES[$m->type] ?? $m->type],
            ['key' => 'date_label', 'label' => 'Ημερομηνία'],
            ['key' => 'location', 'label' => 'Τοποθεσία'],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
            ['key' => 'published_at', 'label' => 'Δημοσίευση', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Βασικά' => [
                Field::make('title', 'Τίτλος')->required()->translatable(),
                $this->slugField(),
                $this->statusField(),
                Field::make('type', 'Τύπος', 'select')->options(self::TYPES)->half(),
                Field::make('user_id', 'Συντάκτης', 'select')->options(User::whereIn('role', ['admin', 'editor', 'contributor'])->orderBy('display_name')->pluck('display_name', 'id')->all())->half(),
                Field::make('subtitle', 'Υπότιτλος', 'textarea')->translatable()->rows(2),
                Field::make('excerpt', 'Περίληψη', 'textarea')->translatable()->rows(2),
                Field::make('thumbnail_media_id', 'Κεντρική εικόνα', 'media'),
                Field::make('categories', 'Κατηγορίες', 'checkboxes')->relation('categories')->options(ActionCategory::orderBy('sort')->orderBy('name')->pluck('name', 'id')->all()),
            ],
            'Στοιχεία δράσης' => [
                Field::make('date_label', 'Ημερομηνία (κείμενο)')->translatable()->half()->placeholder('π.χ. 17-19/07/2026'),
                Field::make('starts_on', 'Ημερομηνία έναρξης', 'date')->half()->help('Για ταξινόμηση.'),
                Field::make('location', 'Τοποθεσία')->translatable()->half(),
                Field::make('participants', 'Συμμετέχοντες')->translatable()->half(),
                Field::make('duration', 'Διάρκεια')->translatable()->half(),
                Field::make('level', 'Επίπεδο')->translatable()->half(),
            ],
            'Περιεχόμενο' => [
                Field::make('intro', 'Εισαγωγή', 'html')->translatable(),
                Field::make('learnings', 'Τι μάθαμε', 'html')->translatable(),
                Field::make('takeaway', 'Takeaway', 'html')->translatable(),
                Field::make('body', 'Κυρίως κείμενο (HTML)', 'html')->editor(false),
            ],
            'Gallery' => [
                Field::make('gallery', 'Εικόνες', 'view')->view('admin.partials.gallery-field', ['urls' => $model?->gallery->pluck('url')->all() ?? []]),
            ],
            'Partner & CTA' => [
                Field::make('partner_name', 'Partner')->translatable()->half(),
                Field::make('partner_logo_media_id', 'Logo partner', 'media'),
                Field::make('cta_text', 'CTA κείμενο')->translatable()->half(),
                Field::make('cta_url', 'CTA URL', 'url')->half(),
            ],
            'SEO' => $this->seoFields(),
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return parent::extraRules($request, $model) + Gallery::RULES;
    }

    public function afterSave(Model $model, Request $request): void
    {
        Gallery::sync($model->gallery(), $request);
        parent::afterSave($model, $request);
    }
}
