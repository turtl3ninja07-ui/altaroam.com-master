<?php

namespace App\Services\Imports;

use RuntimeException;

/** A user-facing import problem (bad manifest, bad CSV …); the message is shown as is. */
class ImportException extends RuntimeException {}
