<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\OpenData\OpenData;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Base for the open data API controllers: cached JSON with Last-Modified. */
abstract class OpenDataController extends Controller
{
    protected const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** @param  Closure(): array{body: array, modified: ?int}  $build */
    protected function cached(Request $request, Closure $build, string $contentType = 'application/json'): JsonResponse
    {
        $payload = OpenData::remember($request, $build);

        $response = response()->json($payload['body'], 200, [], self::JSON_FLAGS);
        $response->headers->set('Content-Type', $contentType.'; charset=UTF-8');
        if ($payload['modified'] ?? null) {
            $response->setLastModified(Carbon::createFromTimestamp($payload['modified']));
        }

        return $response;
    }

    /** Standard list envelope: data + pagination meta + links + licence. */
    protected function page(Request $request, LengthAwarePaginator $paginator, array $data): array
    {
        $paginator->appends($request->except('page'));

        return [
            'data' => $data,
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'lang' => OpenData::locale($request),
            ] + OpenData::meta(),
            'links' => [
                'self' => $paginator->url($paginator->currentPage()),
                'first' => $paginator->url(1),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
                'last' => $paginator->url($paginator->lastPage()),
            ],
        ];
    }

    /** Single-item envelope. */
    protected function item(Request $request, array $data): array
    {
        return ['data' => $data, 'meta' => ['lang' => OpenData::locale($request)] + OpenData::meta()];
    }
}
