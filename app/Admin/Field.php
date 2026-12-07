<?php

namespace App\Admin;

use Closure;

/**
 * A form field definition for the generic admin resource forms.
 *
 * Types: text, textarea, html, number, decimal, date, datetime (datetime-local), url, email, select, radio,
 * checkbox, checkboxes (belongsToMany ids / json array), media, tags (json array
 * from a comma list), lines (json array, one per line), json, readonly, view (custom Blade partial).
 */
class Field
{
    public string $type = 'text';

    public bool $required = false;

    public bool $translatable = false;

    public array $rules = [];

    public array $options = [];

    public ?string $help = null;

    public ?string $placeholder = null;

    public string $width = 'full';

    public ?string $relation = null;

    public ?string $view = null;

    public array $viewData = [];

    public ?Closure $value = null;

    public bool $disabled = false;

    public int $rows = 4;

    /** Not a model column: handled by the resource's afterSave(). */
    public bool $virtual = false;

    /** html fields: show the rich-text editor (Tiptap) over the textarea. */
    public bool $editor = true;

    /** html fields: run Html::sanitize() on save. */
    public bool $sanitize = true;

    public function __construct(public string $name, public string $label) {}

    public static function make(string $name, string $label, string $type = 'text'): static
    {
        return (new static($name, $label))->type($type);
    }

    public function type(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function required(bool $required = true): static
    {
        $this->required = $required;

        return $this;
    }

    public function translatable(bool $translatable = true): static
    {
        $this->translatable = $translatable;

        return $this;
    }

    public function rules(array $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function help(?string $help): static
    {
        $this->help = $help;

        return $this;
    }

    public function placeholder(?string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function full(): static
    {
        $this->width = 'full';

        return $this;
    }

    public function half(): static
    {
        $this->width = 'half';

        return $this;
    }

    public function third(): static
    {
        $this->width = 'third';

        return $this;
    }

    public function rows(int $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    public function disabled(bool $disabled = true): static
    {
        $this->disabled = $disabled;

        return $this;
    }

    /** belongsToMany relation name for `checkboxes` fields (ids synced after save). */
    public function relation(string $relation): static
    {
        $this->relation = $relation;

        return $this;
    }

    public function virtual(bool $virtual = true): static
    {
        $this->virtual = $virtual;

        return $this;
    }

    /** html fields: rich-text editor on/off (off = raw HTML source textarea). */
    public function editor(bool $editor = true): static
    {
        $this->editor = $editor;

        return $this;
    }

    /** html fields: whitelist-sanitize the value on save (on by default). */
    public function sanitize(bool $sanitize = true): static
    {
        $this->sanitize = $sanitize;

        return $this;
    }

    public function isRichText(): bool
    {
        return $this->type === 'html' && $this->editor && ! $this->disabled;
    }

    public function sanitizes(): bool
    {
        return $this->type === 'html' && $this->sanitize;
    }

    /** Custom value resolver for display (readonly fields). */
    public function value(Closure $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function view(string $view, array $data = []): static
    {
        $this->type = 'view';
        $this->view = $view;
        $this->viewData = $data;

        return $this;
    }

    /** Whether the field maps to a model column that the generic fill() writes. */
    public function isColumn(): bool
    {
        return ! in_array($this->type, ['readonly', 'view'], true) && ! $this->relation && ! $this->virtual;
    }

    public function validationRules(): array
    {
        $base = match ($this->type) {
            'number' => ['integer'],
            'decimal' => ['numeric'],
            'date', 'datetime' => ['date'],
            'url' => ['url:http,https', 'max:500'],
            'email' => ['email', 'max:191'],
            'text' => ['string', 'max:255'],
            'textarea', 'html', 'lines' => ['string'],
            'select', 'radio' => $this->options ? ['in:'.implode(',', array_map('strval', array_keys($this->options)))] : [],
            'checkbox' => ['boolean'],
            'checkboxes' => ['array'],
            'media' => ['integer'],
            'json' => ['json'],
            'tags' => ['string'],
            default => [],
        };

        return array_merge([$this->required ? 'required' : 'nullable'], $base, $this->rules);
    }
}
