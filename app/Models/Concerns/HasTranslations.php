<?php

namespace App\Models\Concerns;

use App\Models\Translation;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Per-field translations for models whose Greek content lives in their own
 * columns. Models list their translatable fields in $translatable.
 *
 *   $route->tr('title')          // current locale, falls back to Greek
 *   $route->setTranslation('en', 'title', 'Andros Route')
 */
trait HasTranslations
{
    public function translations(): MorphMany
    {
        return $this->morphMany(Translation::class, 'translatable');
    }

    public function tr(string $field, ?string $locale = null): mixed
    {
        $locale ??= app()->getLocale();
        if ($locale !== config('app.default_locale') && in_array($field, $this->translatable ?? [], true)) {
            $translation = $this->translations->first(fn ($t) => $t->locale === $locale && $t->field === $field);
            if ($translation && filled($translation->value)) {
                if (! $this->isJsonTranslatable($field)) {
                    return $translation->value;
                }
                // array/json-cast fields store their translation as JSON text
                $decoded = json_decode($translation->value, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return $this->getAttribute($field);
    }

    public function translationFor(string $locale, string $field): ?string
    {
        return $this->translations->first(fn ($t) => $t->locale === $locale && $t->field === $field)?->value;
    }

    public function setTranslation(string $locale, string $field, ?string $value): void
    {
        if (blank($value)) {
            $this->translations()->where(compact('locale', 'field'))->delete();
        } else {
            $this->translations()->updateOrCreate(compact('locale', 'field'), ['value' => $value]);
        }
        $this->unsetRelation('translations');
    }

    public function translatableFields(): array
    {
        return $this->translatable ?? [];
    }

    /** Array/JSON-cast translatable fields: their translation is stored as JSON text and tr() decodes it. */
    public function isJsonTranslatable(string $field): bool
    {
        return $this->hasCast($field, ['array', 'json', 'object', 'collection', 'encrypted:array', 'encrypted:collection']);
    }
}
