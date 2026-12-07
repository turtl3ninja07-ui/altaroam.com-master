<?php

namespace App\Http\Controllers\App\Safety;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\HazardAlertResource;
use App\Models\HazardAlert;
use App\Models\Refuge;
use App\Models\RouteRegion;
use App\Support\AppApi\Lookup;
use App\Support\Safety\Hazards;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Trail closures and hazard alerts (fire risk, snow, floods, rockfall…).
 *
 * @tags Safety
 */
class AlertController extends Controller
{
    /**
     * Active alerts, most severe first. Filter by `route` (id or slug: alerts that apply
     * to it, also through its region or the alert area), `refuge` (id or slug) or `region`.
     *
     * @unauthenticated
     */
    public function index(Request $request, Hazards $hazards): AnonymousResourceCollection
    {
        $data = $request->validate([
            'route' => ['nullable', 'string', 'max:200'],
            'refuge' => ['nullable', 'string', 'max:200'],
            'region' => ['nullable', 'string', 'max:200'],
        ]);

        $alerts = $hazards->active();
        if (filled($data['route'] ?? null)) {
            $alerts = $hazards->forRoute(Lookup::publishedRoute($data['route']));
        }
        if (filled($data['refuge'] ?? null)) {
            /** @var Refuge $refuge */
            $refuge = Lookup::find(Refuge::query()->where('status', 'published'), $data['refuge']);
            $alerts = $alerts->intersect($hazards->forRefuge($refuge));
        }
        if (filled($data['region'] ?? null)) {
            $region = Lookup::find(RouteRegion::query(), $data['region']);
            $alerts = $alerts->filter(fn (HazardAlert $a) => $a->regions->contains('id', $region->id));
        }

        return HazardAlertResource::collection($alerts->values());
    }

    /**
     * An alert that is in effect now or announced for later.
     *
     * @unauthenticated
     */
    public function show(int $alert): HazardAlertResource
    {
        $model = HazardAlert::with(['translations', 'routes:id', 'refuges:id', 'regions:id'])->findOrFail($alert);
        abort_unless($model->isCurrentOrUpcoming(), 404);

        return new HazardAlertResource($model);
    }
}
