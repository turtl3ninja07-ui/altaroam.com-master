<?php

namespace App\Http\Controllers\App\Places;

use App\Http\Controllers\App\Places\Concerns\PlacesHelpers;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\RefugeDetailResource;
use App\Http\Resources\App\RefugeResource;
use App\Models\Refuge;
use App\Models\RefugeAvailability;
use App\Models\RefugeRegion;
use App\Support\Discovery\GeoQuery;
use App\Support\Refuges\Availability;
use App\Support\Safety\Hazards;
use App\View\Components\Partners\Local;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mountain refuges: list (region, search, nearby), the refuge page as JSON,
 * the availability calendar and the refuge regions.
 *
 * @tags Refuges
 */
class RefugeController extends Controller
{
    use PlacesHelpers;

    /** Months of availability included in the refuge detail by default. */
    private const DETAIL_MONTHS = 3;

    /**
     * List refuges.
     *
     * Published refuges, newest first (nearest first with `near`).
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** Refuge region slug or id (see /refuge-regions). */
            'region' => ['nullable', 'string', 'max:200'],
            /** Search in name, mountain and location. */
            'q' => ['nullable', 'string', 'max:100'],
            ...$this->nearRules(),
            ...$this->pagingRules(),
        ]);

        $query = Refuge::query()->with(['translations', 'region.translations'])->where('refuges.status', 'published');

        if (filled($region = $request->query('region'))) {
            $id = RefugeRegion::where(ctype_digit((string) $region) ? 'id' : 'slug', $region)->value('id');
            $query->where('refuge_region_id', $id ?? 0);
        }
        if (filled($q = trim((string) $request->query('q')))) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn (Builder $w) => $w->where('refuges.title', 'like', $like)
                ->orWhere('refuges.mountain', 'like', $like)
                ->orWhere('refuges.location', 'like', $like)
                ->orWhereHas('translations', fn ($t) => $t->whereIn('field', ['title', 'mountain', 'location'])->where('value', 'like', $like)));
        }

        if ($near = $this->near($request)) {
            GeoQuery::within($query, 'refuges.latitude', 'refuges.longitude', ...$near);
        } else {
            $query->orderByDesc('refuges.created_at')->orderByDesc('refuges.id');
        }

        return RefugeResource::collection($query->paginate($this->perPage($request))->withQueryString());
    }

    /**
     * Refuge detail.
     *
     * By id or slug: texts, facts, public contact, manager organisation, active
     * hazard alerts, local partners, availability for the coming months.
     *
     * @unauthenticated
     */
    public function show(Request $request, string $refuge): RefugeDetailResource
    {
        $request->validate([
            /** Months of availability calendar to include (default 3, max 18). */
            'months' => ['nullable', 'integer', 'min:1', 'max:'.Availability::MONTHS_AHEAD],
        ]);

        $refuge = $this->refuge($refuge);
        $refuge->load(['translations', 'region.translations', 'managerOrganization.translations', 'managerOrganization.logo']);

        $from = CarbonImmutable::today();
        $to = $from->addMonths((int) $request->query('months', self::DETAIL_MONTHS));

        $others = $refuge->refuge_region_id
            ? Refuge::with('translations')->where('status', 'published')
                ->where('refuge_region_id', $refuge->refuge_region_id)
                ->whereKeyNot($refuge->getKey())
                ->orderByDesc('elevation_m')->limit(6)->get()
            : collect();

        return new RefugeDetailResource(
            $refuge,
            app(Hazards::class)->forRefuge($refuge),
            (new Local($refuge, 12))->partners,
            $this->calendar($refuge, $from, $to),
            $others,
        );
    }

    /**
     * Refuge availability calendar.
     *
     * Between two dates (max 366 days): the ranges the refuge maintains and one
     * entry per day (open, closed, full or null = no update).
     *
     * @unauthenticated
     */
    public function availability(Request $request, string $refuge): JsonResponse
    {
        $data = $request->validate([
            /** First day (Y-m-d), default today. */
            'from' => ['nullable', 'date_format:Y-m-d'],
            /** Last day (Y-m-d), default three months after `from`. */
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $refuge = $this->refuge($refuge);

        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : CarbonImmutable::today();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : $from->addMonths(self::DETAIL_MONTHS);
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['to' => __('app_places.availability_span')]);
        }

        return response()->json(['data' => $this->calendar($refuge, $from, $to)]);
    }

    /**
     * List refuge regions.
     *
     * With the number of published refuges in each.
     *
     * @unauthenticated
     */
    public function regions(): JsonResponse
    {
        $counts = DB::table('refuges')->where('status', 'published')->whereNull('deleted_at')
            ->whereNotNull('refuge_region_id')->groupBy('refuge_region_id')
            ->pluck(DB::raw('count(*)'), 'refuge_region_id');

        $regions = RefugeRegion::with('translations')->orderBy('sort')->orderBy('name')->get()
            ->map(fn (RefugeRegion $r) => [
                'id' => (int) $r->id,
                'slug' => (string) $r->slug,
                'name' => (string) $r->tr('name'),
                'description' => $r->tr('description') ?: null,
                'refuges_count' => (int) ($counts[$r->id] ?? 0),
                'url' => lroute('refuges.index', ['refuge_region' => $r->slug]),
            ]);

        return response()->json(['data' => $regions->values()]);
    }

    private function refuge(string $key): Refuge
    {
        return $this->findByKey(Refuge::query()->where('status', 'published'), $key);
    }

    /** @return array{from: string, to: string, accepts_requests: bool, ranges: list<array>, days: list<array>} */
    private function calendar(Refuge $refuge, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ranges = Availability::ranges($refuge, $from, $to);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'accepts_requests' => (bool) $refuge->accepts_requests,
            'ranges' => $this->ranges($ranges),
            'days' => Availability::days($ranges, $from, $to),
        ];
    }

    private function ranges(Collection $ranges): array
    {
        return $ranges->sortBy('starts_on')->map(fn (RefugeAvailability $r) => [
            'from' => $r->starts_on->toDateString(),
            'to' => $r->ends_on->toDateString(),
            /** open | closed | full */
            'status' => (string) $r->status,
            'status_label' => (string) __('stays.status.'.$r->status),
            'note' => filled($r->note) ? (string) $r->note : null,
        ])->values()->all();
    }
}
