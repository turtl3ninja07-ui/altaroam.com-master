<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Refuge;
use App\Support\OpenData\OpenData;
use App\Support\OpenData\Transformers;
use App\Support\Seo\PublicContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/refuges — published mountain refuges. */
class RefugesController extends OpenDataController
{
    public function index(Request $request): JsonResponse
    {
        return $this->cached($request, function () use ($request) {
            $locale = OpenData::locale($request);
            $paginator = self::filtered($request)
                ->with(['translations', 'region.translations'])
                ->paginate(OpenData::perPage($request), ['*'], 'page', max(1, (int) $request->query('page', 1)));

            return [
                'body' => $this->page($request, $paginator, $paginator->getCollection()->map(fn (Refuge $r) => Transformers::refuge($r, $locale))->all()),
                'modified' => OpenData::latest($paginator->getCollection()->pluck('updated_at')),
            ];
        });
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->cached($request, function () use ($request, $slug) {
            $refuge = PublicContent::refuges()->with(['translations', 'region.translations'])->where('slug', $slug)->firstOrFail();

            return [
                'body' => $this->item($request, Transformers::refuge($refuge, OpenData::locale($request))),
                'modified' => OpenData::latest([$refuge->updated_at]),
            ];
        });
    }

    /** Shared by the list and the GeoJSON collection. */
    public static function filtered(Request $request): Builder
    {
        $query = PublicContent::refuges();

        if (($region = trim((string) $request->query('region', ''))) !== '') {
            $query->whereHas('region', fn (Builder $q) => $q->where('slug', $region));
        }
        if (($search = mb_substr(trim((string) $request->query('q', '')), 0, 100)) !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('mountain', 'like', $like)
                ->orWhereHas('translations', fn (Builder $t) => $t->where('field', 'title')->where('value', 'like', $like)));
        }
        if (is_numeric($min = $request->query('min_elevation'))) {
            $query->where('elevation_m', '>=', (int) $min);
        }
        if ($bbox = OpenData::bbox($request)) {
            $query->whereBetween('longitude', [$bbox[0], $bbox[2]])->whereBetween('latitude', [$bbox[1], $bbox[3]]);
        }

        return $query->orderBy('id');
    }
}
