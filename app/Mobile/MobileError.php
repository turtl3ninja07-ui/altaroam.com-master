<?php

namespace App\Mobile;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A WP_Error as the REST server serialised it: {code, message, data:{status, …}}. */
class MobileError extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function routeNotFound(): self
    {
        return new self('altaroam_route_not_found', 'Η διαδρομή δεν βρέθηκε.', 404);
    }

    public static function noRoute(): self
    {
        return new self('rest_no_route', 'No route was found matching the URL and request method.', 404);
    }

    public function render(): JsonResponse
    {
        return MobileResponse::json([
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'data' => ['status' => $this->status] + $this->extra,
        ], $this->status);
    }
}
