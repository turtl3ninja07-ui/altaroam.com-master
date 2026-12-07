<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Support\MediaUploader;
use App\Models\Guide;
use App\Models\GuideSection;
use App\Models\Organization;
use App\Models\User;
use App\Support\Community\Html;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Οδηγοί & Tips with the numbered section builder (guide_sections). */
class GuideResource extends ContentResource
{
    public static string $model = Guide::class;

    public static string $slug = 'guides';

    public static string $label = 'Οδηγοί';

    public static string $singular = 'Οδηγός';

    protected string $publicRoute = 'guides.show';

    protected string $publicParam = 'guide';

    public const CATEGORIES = ['equipment' => 'Εξοπλισμός', 'safety' => 'Ασφάλεια', 'training' => 'Εκπαίδευση', 'general' => 'Γενικά'];

    public const BOX_TYPES = ['none' => 'Χωρίς box', 'tip' => 'Tip', 'warning' => 'Προσοχή', 'advice' => 'Συμβουλή'];

    public function query(): Builder
    {
        return Guide::query()->with('translations', 'sections.translations');
    }

    public function filters(): array
    {
        return parent::filters() + ['category' => ['label' => 'Κατηγορία', 'options' => self::CATEGORIES]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'category', 'label' => 'Κατηγορία', 'sortable' => true, 'value' => fn ($m) => self::CATEGORIES[$m->category] ?? $m->category],
            ['key' => 'sections', 'label' => 'Ενότητες', 'value' => fn ($m) => $m->sections->count()],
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
                Field::make('category', 'Κατηγορία', 'select')->options(self::CATEGORIES)->half(),
                Field::make('user_id', 'Συντάκτης', 'select')->options(User::whereIn('role', ['admin', 'editor', 'contributor'])->orderBy('display_name')->pluck('display_name', 'id')->all())->half(),
                Field::make('subtitle', 'Υπότιτλος', 'textarea')->translatable()->rows(2),
                Field::make('excerpt', 'Περίληψη', 'textarea')->translatable()->rows(2),
                Field::make('reading_time', 'Χρόνος ανάγνωσης')->translatable()->half()->placeholder('8 λεπτά ανάγνωση'),
                Field::make('show_navigator', 'Navigator (TOC, share, author box)', 'checkbox')->half(),
                Field::make('thumbnail_media_id', 'Κεντρική εικόνα', 'media'),
            ],
            'Ενότητες' => [
                Field::make('sections', 'Ενότητες', 'view')->view('admin.guides.sections', ['boxTypes' => self::BOX_TYPES]),
            ],
            'Πηγή περιεχομένου' => [
                Field::make('source_enabled', 'Εμφάνιση πηγής', 'checkbox'),
                Field::make('source_mode', 'Τύπος πηγής', 'select')->options(['ecosystem' => 'EcoSystem φορέας', 'external' => 'Εξωτερική πηγή'])->half(),
                Field::make('source_organization_id', 'Φορέας EcoSystem', 'select')->options(Organization::orderBy('title')->pluck('title', 'id')->all())->half(),
                Field::make('source_external_name', 'Εξωτερική πηγή: όνομα')->half(),
                Field::make('source_external_url', 'Εξωτερική πηγή: URL', 'url')->half(),
                Field::make('source_external_logo_media_id', 'Εξωτερική πηγή: logo', 'media'),
                Field::make('source_text', 'Κείμενο πηγής', 'textarea')->translatable(),
            ],
            'SEO' => $this->seoFields(),
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return parent::extraRules($request, $model) + [
            'sections' => ['nullable', 'array', 'max:30'],
            'sections.*.id' => ['nullable', 'integer'],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.content' => ['nullable', 'string'],
            'sections.*.box_type' => ['nullable', 'in:'.implode(',', array_keys(self::BOX_TYPES))],
            'sections.*.box_content' => ['nullable', 'string'],
            'sections.*.image_media_id' => ['nullable', 'integer'],
            'sections.*.image_media_id__upload' => array_merge(['nullable'], MediaUploader::IMAGE_RULES),
            'sections.*.en.title' => ['nullable', 'string', 'max:255'],
            'sections.*.en.content' => ['nullable', 'string'],
            'sections.*.en.box_content' => ['nullable', 'string'],
        ];
    }

    public function afterSave(Model $model, Request $request): void
    {
        if ($request->has('sections_present')) {
            $this->syncSections($model, $request);
        }
        parent::afterSave($model, $request);
    }

    private function syncSections(Guide $guide, Request $request): void
    {
        $rows = array_values(array_filter((array) $request->input('sections', []), fn ($row) => filled($row['title'] ?? null) || filled($row['content'] ?? null) || filled($row['box_content'] ?? null)));
        $keep = collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        $removed = $guide->sections()->whereNotIn('id', $keep)->get();
        foreach ($removed as $section) {
            $section->translations()->delete();
            $section->delete();
        }
        // Free the unique (guide_id, position) slots before re-numbering.
        $guide->sections()->update(['position' => \DB::raw('position + 100')]);

        foreach ($rows as $i => $row) {
            $section = $guide->sections()->whereKey($row['id'] ?? 0)->first() ?? new GuideSection(['guide_id' => $guide->id]);
            $image = $row['image_media_id'] ?? null;
            if ($file = $request->file("sections.{$i}.image_media_id__upload")) {
                $image = MediaUploader::store($file, $request->user()?->id)->id;
            }
            $section->fill([
                'position' => $i + 1,
                'title' => $row['title'] ?? null,
                'content' => Html::sanitizeOrNull($row['content'] ?? null),
                'box_type' => $row['box_type'] ?? 'none',
                'box_content' => Html::sanitizeOrNull($row['box_content'] ?? null),
                'image_media_id' => filled($image) ? (int) $image : null,
            ])->save();
            foreach (['title', 'content', 'box_content'] as $field) {
                $value = $row['en'][$field] ?? null;
                $section->setTranslation('en', $field, $field === 'title' ? $value : Html::sanitizeOrNull($value));
            }
        }
    }
}
