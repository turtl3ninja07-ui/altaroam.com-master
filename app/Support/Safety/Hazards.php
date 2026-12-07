<?php

namespace App\Support\Safety;

use App\Models\HazardAlert;
use App\Models\Refuge;
use App\Models\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which hazard alerts apply to a route or refuge. Registered as a scoped
 * singleton (SafetyServiceProvider): the active alerts are loaded once per
 * request, so the routes archive can badge every card without N+1 queries.
 */
class Hazards
{
    /** @var Collection<int, HazardAlert>|null */
    private ?Collection $active = null;

    /** @var array<int, array<int, true>> route_region_id => route ids */
    private array $regionRoutes = [];

    private ?int $requestId = null;

    /** @return Collection<int, HazardAlert> most severe first */
    public function active(): Collection
    {
        // Bound to the current request object as well (tests and long-running workers reuse the container)
        $request = spl_object_id(request());
        if ($this->active === null || $this->requestId !== $request) {
            $this->regionRoutes = [];
            $this->active = $this->load();
            $this->requestId = $request;
        }

        return $this->active;
    }

    /** @return Collection<int, HazardAlert> */
    public function forRoute(Route $route): Collection
    {
        return $this->active()->filter(fn (HazardAlert $alert) => $this->appliesToRoute($alert, $route))->values();
    }

    /** @return Collection<int, HazardAlert> */
    public function forRefuge(Refuge $refuge): Collection
    {
        $lat = is_numeric($refuge->getAttribute('latitude')) ? (float) $refuge->getAttribute('latitude') : null;
        $lng = is_numeric($refuge->getAttribute('longitude')) ? (float) $refuge->getAttribute('longitude') : null;

        return $this->active()->filter(fn (HazardAlert $alert) => $alert->refuges->contains('id', $refuge->id) || $alert->covers($lat, $lng))->values();
    }

    /**
     * Every published route an alert applies to (attached, in an attached region, or
     * starting inside its radius) — the audience of the "alert published" email.
     *
     * @return list<int>
     */
    public static function affectedRouteIds(HazardAlert $alert): array
    {
        $ids = $alert->routes()->pluck('routes.id')->all();

        $regionIds = $alert->regions()->pluck('route_regions.id')->all();
        if ($regionIds) {
            $ids = array_merge($ids, DB::table('route_route_region')->whereIn('route_region_id', $regionIds)->pluck('route_id')->all());
        }

        if ($alert->hasArea()) {
            // Bounding box in SQL, exact distance in PHP
            $dLat = $alert->radius_km / 111.0;
            $dLng = $alert->radius_km / max(1.0, 111.0 * cos(deg2rad($alert->latitude)));
            Route::query()->published()
                ->whereBetween('start_lat', [$alert->latitude - $dLat, $alert->latitude + $dLat])
                ->whereBetween('start_lng', [$alert->longitude - $dLng, $alert->longitude + $dLng])
                ->get(['id', 'start_lat', 'start_lng'])
                ->each(function (Route $route) use ($alert, &$ids) {
                    if ($alert->covers($route->start_lat, $route->start_lng)) {
                        $ids[] = $route->id;
                    }
                });
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        return $ids ? Route::query()->published()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
    }

    private function appliesToRoute(HazardAlert $alert, Route $route): bool
    {
        if ($alert->routes->contains('id', $route->id)) {
            return true;
        }
        foreach ($alert->regions as $region) {
            if (isset($this->regionRoutes[$region->id][$route->id])) {
                return true;
            }
        }

        return $alert->covers($route->start_lat, $route->start_lng);
    }

    /** @return Collection<int, HazardAlert> */
    private function load(): Collection
    {
        $alerts = HazardAlert::query()->active()
            ->with(['translations', 'routes:id', 'refuges:id', 'regions:id'])
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->get()
            ->sortByDesc(fn (HazardAlert $a) => $a->severityRank())
            ->values();

        $regionIds = $alerts->flatMap(fn (HazardAlert $a) => $a->regions->pluck('id'))->unique()->values()->all();
        if ($regionIds) {
            foreach (DB::table('route_route_region')->whereIn('route_region_id', $regionIds)->get(['route_region_id', 'route_id']) as $row) {
                $this->regionRoutes[(int) $row->route_region_id][(int) $row->route_id] = true;
            }
        }

        return $alerts;
    }
}
