<?php

namespace App\Mobile;

use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Symfony normalises Cache-Control (sorted directives + "private"); the legacy
 * API sent "no-store, no-cache, must-revalidate, max-age=0" verbatim.
 */
class RawCacheControlHeaderBag extends ResponseHeaderBag
{
    private ?string $rawCacheControl = null;

    public function set(string $key, string|array|null $values, bool $replace = true): void
    {
        if (strtolower($key) === 'cache-control') {
            $this->rawCacheControl = is_array($values) ? implode(', ', $values) : $values;
        }
        parent::set($key, $values, $replace);
    }

    protected function computeCacheControlValue(): string
    {
        return $this->rawCacheControl ?? parent::computeCacheControlValue();
    }
}
