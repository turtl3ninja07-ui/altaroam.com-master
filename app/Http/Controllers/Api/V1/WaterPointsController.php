<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\WaterPoint;
use App\Support\OpenData\OpenData;
use App\Support\OpenData\Transformers;
use App\Support\Seo\PublicContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/water-points — published water sources along published routes. */
class WaterPointsController extends OpenDataController
{
    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $paginator = self::filtered($request)
                ->paginate(OpenData::perPage($request, 50, 500), ['*'], 'page', max(1, (int) $request->query('page', 1)));
            $slugs = self::routeSlugs($paginator->getCollection()->pluck('route_id')->filter()->unique()->all());

            return [
                'body' => $this->page($request, $paginator, $paginator->getCollection()
                    ->map(fn (WaterPoint $w) => Transformers::waterPoint($w, $slugs[$w->route_id] ?? null))->all()),
                'modified' => OpenData::latest($paginator->getCollection()->pluck('updated_at')),
            ];
        });
    }

    public static function filtered(Request $request): Builder
    {
        $query = WaterPoint::query()
            ->where('status', 'published')
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->whereIn('route_id', PublicContent::routes()->reorder()->select('id'));

        if (($route = trim((string) $request->query('route', ''))) !== '') {
            $query->whereIn('route_id', PublicContent::routes()->reorder()->where('slug', $route)->select('id'));
        }
        if (in_array($source = (string) $request->query('source', ''), ['osm', 'altaroam'], true)) {
            $source === 'osm' ? $query->where('source', 'osm') : $query->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'osm'));
        }
        if ($bbox = OpenData::bbox($request)) {
            $query->whereBetween('longitude', [$bbox[0], $bbox[2]])->whereBetween('latitude', [$bbox[1], $bbox[3]]);
        }

        return $query->orderBy('id');
    }

    /** @return array<int, string> route id → slug */
    public static function routeSlugs(array $ids): array
    {
        return $ids ? PublicContent::routes()->reorder()->whereKey($ids)->pluck('slug', 'id')->all() : [];
    }
}
