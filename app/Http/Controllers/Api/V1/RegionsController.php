<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\RefugeRegion;
use App\Models\RouteRegion;
use App\Support\OpenData\OpenData;
use App\Support\OpenData\Transformers;
use App\Support\Seo\PublicContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** /api/v1/regions — route regions and refuge regions with their published counts. */
class RegionsController extends OpenDataController
{
    public function __invoke(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $locale = OpenData::locale($request);

            $routeCounts = DB::table('route_route_region')
                ->whereIn('route_id', PublicContent::routes()->reorder()->select('id'))
                ->groupBy('route_region_id')
                ->pluck(DB::raw('count(*)'), 'route_region_id');
            $refugeCounts = PublicContent::refuges()->reorder()
                ->whereNotNull('refuge_region_id')
                ->groupBy('refuge_region_id')
                ->pluck(DB::raw('count(*)'), 'refuge_region_id');

            $type = (string) $request->query('type', '');

            return [
                'body' => [
                    'data' => array_filter([
                        'routes' => $type === 'refuges' ? null : RouteRegion::with('translations')->orderBy('sort')->orderBy('name')->get()
                            ->map(fn (RouteRegion $r) => Transformers::region($r, $locale, (int) ($routeCounts[$r->id] ?? 0)))
                            ->filter(fn ($r) => $r['count'] > 0)->values()->all(),
                        'refuges' => $type === 'routes' ? null : RefugeRegion::with('translations')->orderBy('sort')->orderBy('name')->get()
                            ->map(fn (RefugeRegion $r) => Transformers::region($r, $locale, (int) ($refugeCounts[$r->id] ?? 0)))
                            ->filter(fn ($r) => $r['count'] > 0)->values()->all(),
                    ], fn ($v) => $v !== null),
                    'meta' => ['lang' => $locale] + OpenData::meta(),
                ],
                'modified' => null,
            ];
        });
    }
}
