<?php

namespace App\Services\TrailIntelligence;

use RuntimeException;

/**
 * Validation / analysis failure of the Trail Intelligence Engine.
 * The message is user-facing Greek text; the code is the HTTP status the
 * legacy AJAX endpoint returned (400 validation, 410 expired analysis).
 */
class TrailIntelligenceException extends RuntimeException {}
