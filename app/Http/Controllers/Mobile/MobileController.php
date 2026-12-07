<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Mobile\MobileError;
use App\Mobile\MobileResponse;
use App\Models\Route;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class MobileController extends Controller
{
    /**
     * WP_REST_Request::get_param(): JSON body (any method), then form body,
     * then query string, then URL parameters.
     */
    protected function param(Request $request, string $key): mixed
    {
        if ($request->isJson()) {
            $json = $request->json()->all();
            if (array_key_exists($key, $json)) {
                return $json[$key];
            }
        }
        if ($request->request->has($key)) {
            return $request->request->all()[$key];
        }
        if ($request->query->has($key)) {
            return $request->query->all()[$key];
        }

        return $request->route($key);
    }

    /** absint() */
    protected function absint(mixed $value): int
    {
        return is_scalar($value) ? abs((int) $value) : 0;
    }

    protected function json(mixed $data, int $status = 200): JsonResponse
    {
        return MobileResponse::json($data, $status);
    }

    /** altaroam_mobile_v1_valid_route(): a published route, else 404. */
    protected function publishedRoute(int $id): Route
    {
        $route = $id ? Route::published()->find($id) : null;
        if (! $route) {
            throw MobileError::routeNotFound();
        }

        return $route;
    }
}
