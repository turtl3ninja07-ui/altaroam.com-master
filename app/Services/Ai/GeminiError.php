<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Internal per-model Gemini failure used for retry / fallback decisions.
 *
 * @internal
 */
final class GeminiError extends RuntimeException
{
    public function __construct(string $message, int $code = 0, public readonly bool $transient = false)
    {
        parent::__construct($message, $code);
    }

    /** Model-availability and temporary errors may succeed on another model; key/permission/quota errors stop. */
    public function canTryNextModel(): bool
    {
        if ($this->transient) {
            return true;
        }
        $message = strtolower($this->getMessage());
        foreach (['model', 'not found', 'no longer available', 'not available', 'unsupported', 'does not support generatecontent', 'retired', 'deprecated'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }
}
