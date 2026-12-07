<?php

namespace App\View\Components\Partners;

use App\Models\LocalPartner;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\Perf\Cached;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * "Local partners" block for route, refuge and region pages: partners linked to
 * the page itself or to its region, active sponsorships first ("Sponsored").
 *
 *   <x-partners.local :for="$trail" />  <x-partners.local :for="$refuge" />  <x-partners.local :for="$region" />
 */
class Local extends Component
{
    public Collection $partners;

    public function __construct(public ?Model $for = null, public int $limit = 6, public string $variant = 'panel')
    {
        // No published partner at all (cached) → no query
        $any = Cached::remember('partners.any', 600, fn () => LocalPartner::query()->published()->exists());
        $links = $for && $any ? $this->links($for) : [];
        $this->partners = $links === [] ? collect() : LocalPartner::query()->published()
            ->with(['translations', 'logo'])
            ->whereIn('id', DB::table('local_partner_links')->select('local_partner_id')->where(function ($q) use ($links) {
                foreach ($links as [$type, $ids]) {
                    $q->orWhere(fn ($w) => $w->where('linkable_type', $type)->whereIn('linkable_id', $ids));
                }
            }))
            ->displayOrder()
            ->limit($limit)
            ->get();
    }

    public function shouldRender(): bool
    {
        return $this->partners->isNotEmpty();
    }

    /** @return list<array{0: class-string<Model>, 1: list<int>|Builder}> */
    private function links(Model $for): array
    {
        $links = [[$for::class, [$for->getKey()]]];
        if ($for instanceof Route) {
            // The route's regions as a subquery (keeps the route page at one extra query)
            $links[] = [RouteRegion::class, $for->relationLoaded('regions')
                ? $for->regions->modelKeys()
                : DB::table('route_route_region')->select('route_region_id')->where('route_id', $for->getKey())];
        } elseif ($for instanceof Refuge && $for->refuge_region_id) {
            $links[] = [RefugeRegion::class, [(int) $for->refuge_region_id]];
        } elseif (! $for instanceof RouteRegion && ! $for instanceof RefugeRegion) {
            return [];
        }

        return $links;
    }

    public function render(): View
    {
        return view('components.partners.local');
    }
}
