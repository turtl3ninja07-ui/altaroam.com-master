<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Failure of an AI provider call or a guarded server-side fetch.
 * The message is user-facing (Greek, as in the legacy tools).
 */
class AiException extends RuntimeException {}
