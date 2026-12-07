<?php

namespace App\Mobile;

use Illuminate\Http\JsonResponse;

class MobileResponse
{
    /**
     * wp_json_encode() with the REST defaults: slashes and unicode escaped,
     * no pretty print (the JsonResponse default flags are the same).
     */
    public static function json(mixed $data, int $status = 200): JsonResponse
    {
        return self::withLegacyFloats(fn () => new JsonResponse($data, $status, ['Content-Type' => 'application/json; charset=UTF-8']));
    }

    /**
     * The live WordPress host runs with serialize_precision = 100, so floats were
     * written as their exact decimal expansion (37.5541057 → 37.55410570000000092250…).
     * JSON.parse() yields the same double either way; this keeps the bytes identical.
     *
     * @template T
     *
     * @param  callable(): T  $encode
     * @return T
     */
    public static function withLegacyFloats(callable $encode): mixed
    {
        $precision = (string) config('mobile.serialize_precision', '-1');
        $previous = ini_get('serialize_precision');
        ini_set('serialize_precision', $precision);
        try {
            return $encode();
        } finally {
            ini_set('serialize_precision', (string) $previous);
        }
    }
}
