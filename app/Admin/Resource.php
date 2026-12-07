<?php

namespace App\Admin;

use App\Admin\Support\Greeklish;
use App\Admin\Support\MediaUploader;
use App\Models\Media;
use App\Support\Community\Html;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

/**
 * Describes one admin screen (list + form) for the generic ResourceController.
 * Subclasses override what they need; custom screens swap in their own form view.
 */
abstract class Resource
{
    /** @var class-string<Model> */
    public static string $model;

    public static string $slug;

    public static string $label;

    public static string $singular;

    /** Custom form partial (rendered inside the generic edit page) or null for the field renderer. */
    public ?string $formView = null;

    public int $perPage = 25;

    /** Extra partial rendered in the form's side panel (below Save). */
    public ?string $asideView = null;

    public function query(): Builder
    {
        return static::$model::query();
    }

    /** Columns searched by ?q= */
    public function searchable(): array
    {
        return ['title'];
    }

    /**
     * Filters shown above the table: name => ['label' => …, 'options' => [value => label], 'apply' => fn(Builder, value)].
     * Without `apply`, the filter is a plain where(name, value).
     */
    public function filters(): array
    {
        return [];
    }

    /** Table columns: ['key', 'label', 'sortable' => bool, 'value' => fn(Model) => string|HtmlString, 'class' => …] */
    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
        ];
    }

    public function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    /** Form sections: ['Section title' => [Field, …], …] */
    abstract public function fields(?Model $model): array;

    public function title(Model $model): string
    {
        return (string) ($model->title ?? $model->name ?? '#'.$model->getKey());
    }

    public function publicUrl(Model $model): ?string
    {
        return null;
    }

    public function canCreate(): bool
    {
        return true;
    }

    public function canEdit(?Model $model = null): bool
    {
        return true;
    }

    public function canDelete(?Model $model = null): bool
    {
        return true;
    }

    /**
     * One-click actions on a record (status workflow): name => ['label', 'apply' => fn(Model, Request), 'when' => fn(Model) => bool, 'style', 'confirm'].
     */
    public function actions(): array
    {
        return [];
    }

    /** Extra header buttons on the list screen: [['label' => …, 'url' => …]] */
    public function indexLinks(): array
    {
        return [];
    }

    /** Items for the details panel shown above read-only/moderation forms. */
    public function details(Model $model): array
    {
        return [];
    }

    public function flatFields(?Model $model): array
    {
        return array_merge(...array_values($this->fields($model)) ?: [[]]);
    }

    public function translatableFields(?Model $model): array
    {
        return array_values(array_filter($this->flatFields($model), fn (Field $f) => $f->translatable));
    }

    public function rules(Request $request, ?Model $model): array
    {
        $rules = [];
        foreach ($this->flatFields($model) as $field) {
            if (in_array($field->type, ['readonly', 'view'], true)) {
                continue;
            }
            $rules[$field->name] = $field->validationRules();
            if ($field->type === 'checkboxes') {
                $rules[$field->name.'.*'] = $field->relation ? ['integer'] : ['string', 'max:191'];
            }
            if ($field->type === 'media') {
                $rules[$field->name.'__upload'] = array_merge(['nullable'], MediaUploader::IMAGE_RULES);
            }
            if ($field->translatable) {
                $rules["tr.en.{$field->name}"] = ['nullable', 'string'];
            }
        }

        return array_merge($rules, $this->extraRules($request, $model));
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return [];
    }

    /** Validation attribute names: the field labels. */
    public function attributes(?Model $model): array
    {
        $names = [];
        foreach ($this->flatFields($model) as $field) {
            $names[$field->name] = $field->label;
            $names["tr.en.{$field->name}"] = $field->label.' (EN)';
        }

        return $names;
    }

    /** Copies validated column values onto the model (before save). */
    public function fill(Model $model, array $data, Request $request): void
    {
        foreach ($this->flatFields($model) as $field) {
            if (! $field->isColumn() || $field->disabled) {
                continue;
            }
            $value = Arr::get($data, $field->name);
            $model->{$field->name} = match ($field->type) {
                'checkbox' => $request->boolean($field->name),
                'checkboxes' => array_values(array_filter((array) $value, 'filled')),
                'lines' => $value === null ? null : array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $value)))),
                'tags' => $value === null ? null : array_values(array_filter(array_map('trim', explode(',', (string) $value)))),
                'json' => $value === null || $value === '' ? null : json_decode($value, true),
                'media' => $this->mediaValue($field, $value, $request),
                'html' => $field->sanitizes() ? Html::sanitizeOrNull($value) : ($value === '' ? null : $value),
                default => $value === '' ? null : $value,
            };
        }

        if ($this->hasColumn($model, 'slug')) {
            if (blank($model->slug ?? null) && filled($model->title ?? $model->name ?? null)) {
                $model->slug = Greeklish::unique($model->title ?? $model->name, $model->getTable(), $model->getKey());
            }
        }
    }

    /** Runs after the model is saved: relations, translations, children. */
    public function afterSave(Model $model, Request $request): void
    {
        foreach ($this->flatFields($model) as $field) {
            if ($field->type === 'checkboxes' && $field->relation) {
                $model->{$field->relation}()->sync(array_map('intval', (array) $request->input($field->name, [])));
            }
        }
        $this->saveTranslations($model, $request);
    }

    public function saveTranslations(Model $model, Request $request): void
    {
        if (! method_exists($model, 'setTranslation')) {
            return;
        }
        foreach ($this->translatableFields($model) as $field) {
            if (in_array($field->name, $model->translatableFields(), true) && $request->has("tr.en.{$field->name}")) {
                $value = $request->input("tr.en.{$field->name}");
                $model->setTranslation('en', $field->name, $field->sanitizes() ? Html::sanitizeOrNull($value) : $value);
            }
        }
    }

    /** Current value of a field for the form (old input first). */
    public function formValue(Field $field, ?Model $model): mixed
    {
        if ($field->value) {
            return ($field->value)($model);
        }
        if ($field->relation && $model) {
            return $model->{$field->relation}->modelKeys();
        }
        $value = $model?->getAttribute($field->name);

        return match ($field->type) {
            'tags' => is_array($value) ? implode(', ', $value) : $value,
            'lines' => is_array($value) ? implode("\n", $value) : $value,
            'json' => $value === null ? '' : (is_string($value) ? $value : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'date' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value,
            'datetime' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value,
            default => $value,
        };
    }

    protected function mediaValue(Field $field, mixed $value, Request $request): ?int
    {
        if ($request->hasFile($field->name.'__upload')) {
            return MediaUploader::store($request->file($field->name.'__upload'), $request->user()?->id)->id;
        }

        return filled($value) && Media::whereKey($value)->exists() ? (int) $value : null;
    }

    protected function hasColumn(Model $model, string $column): bool
    {
        static $cache = [];
        $table = $model->getTable();
        $cache[$table] ??= \Schema::getColumnListing($table);

        return in_array($column, $cache[$table], true);
    }

    // ---- Shared option lists ----------------------------------------------------

    public static function statusOptions(): array
    {
        return ['published' => 'Δημοσιευμένο', 'draft' => 'Πρόχειρο'];
    }

    public static function badge(?string $status): HtmlString
    {
        $colors = [
            'published' => 'bg-emerald-100 text-emerald-800', 'approved' => 'bg-emerald-100 text-emerald-800',
            'pending' => 'bg-amber-100 text-amber-800', 'open' => 'bg-amber-100 text-amber-800',
            'draft' => 'bg-zinc-100 text-zinc-700', 'hidden' => 'bg-zinc-200 text-zinc-700',
            'rejected' => 'bg-red-100 text-red-800', 'dismissed' => 'bg-zinc-100 text-zinc-600',
            'demo' => 'bg-orange-100 text-orange-800', 'acknowledged' => 'bg-sky-100 text-sky-800',
            'resolved' => 'bg-emerald-100 text-emerald-800', 'reviewed' => 'bg-sky-100 text-sky-800',
            'actioned' => 'bg-emerald-100 text-emerald-800',
        ];
        $class = $colors[$status] ?? 'bg-zinc-100 text-zinc-700';

        return new HtmlString('<span class="a-badge '.$class.'">'.e($status ?? '—').'</span>');
    }
}
