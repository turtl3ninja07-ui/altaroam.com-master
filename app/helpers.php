<?php

/**
 * URL for a named public route in the current (or given) locale.
 * English routes are registered with an "en." name prefix.
 */
function lroute(string $name, mixed $parameters = [], ?string $locale = null, bool $absolute = true): string
{
    $locale ??= app()->getLocale();
    $localized = $locale === config('app.default_locale') ? $name : "{$locale}.{$name}";

    return route(Route::has($localized) ? $localized : $name, $parameters, $absolute);
}

/** The current page in another locale (language switcher). */
function locale_url(string $locale): string
{
    $current = request()->route();
    $name = $current?->getName();
    if (! $name) {
        return lroute('home', [], $locale);
    }
    $base = preg_replace('/^en\./', '', $name);

    return lroute($base, $current->parameters(), $locale).(request()->getQueryString() ? '?'.request()->getQueryString() : '');
}

/** Absolute URL of a legacy upload path (stored relative to the uploads disk root). */
function upload_url(?string $path): ?string
{
    if (! $path) {
        return null;
    }

    return preg_match('#^https?://#', $path) ? $path : Storage::disk('uploads')->url($path);
}
