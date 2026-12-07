<?php

namespace App\Http\Controllers\App\Places\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Small helpers shared by the places controllers (lookup by id or slug, paging, `near`). */
trait PlacesHelpers
{
    /** Rules for ?page / ?per_page. */
    protected function pagingRules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            /** Items per page (default 20, max 50). */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    protected function perPage(Request $request): int
    {
        return min(max((int) $request->query('per_page', 20), 1), 50);
    }

    /** Rules for ?near=lat,lng&radius_km=. */
    protected function nearRules(): array
    {
        return [
            /** "lat,lng", e.g. "39.88,20.75": nearest first within radius_km. */
            'near' => ['nullable', 'string', 'regex:/^\s*-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?\s*$/'],
            /** Search radius for `near` in km (default 25, max 200). */
            'radius_km' => ['nullable', 'numeric', 'min:1', 'max:200'],
        ];
    }

    /** @return array{0: float, 1: float, 2: float}|null lat, lng, km */
    protected function near(Request $request): ?array
    {
        $near = (string) $request->query('near', '');
        if ($near === '') {
            return null;
        }
        [$lat, $lng] = array_map('floatval', explode(',', $near));
        if (abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        return [$lat, $lng, (float) $request->query('radius_km', 25)];
    }

    /**
     * Finds a model by numeric id or by slug, or 404s.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return T
     */
    protected function findByKey(Builder $query, string $key): Model
    {
        return ctype_digit($key)
            ? $query->whereKey((int) $key)->firstOrFail()
            : $query->where($query->getModel()->getTable().'.slug', $key)->firstOrFail();
    }
}
