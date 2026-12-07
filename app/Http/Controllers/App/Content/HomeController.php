<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\ActionResource;
use App\Http\Resources\App\RefugeBriefResource;
use App\Http\Resources\App\RouteCardResource;
use App\Models\Action;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Support\Community\Img;
use App\Support\Discovery\Collections;
use App\Support\HomeBlocks;
use App\Support\RoutePresenter;
use App\Support\Safety\Hazards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The app home feed (mirrors the website homepage).
 *
 * @tags Home & search
 */
class HomeController extends Controller
{
    /**
     * Home feed: featured (random) and latest routes, refuges, in-season collections,
     * the latest action, featured partners, upcoming events and the active alerts count.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request, Hazards $hazards): JsonResponse
    {
        $ids = HomeBlocks::ids();
        $cards = fn ($query) => RouteCardResource::collection(RouteCardResource::prepare($query->get()))->resolve($request);

        $partners = $ids['partners'] === [] ? collect() : Organization::with('logo', 'translations')
            ->whereIn('id', $ids['partners'])->get()
            ->sortBy(fn (Organization $o) => array_search($o->id, $ids['partners'], true))->values();
        $action = $ids['action'] ? Action::with('thumbnail', 'translations')->find($ids['action']) : null;

        $events = Event::query()->public()->upcoming()->with('translations')
            ->orderBy('starts_at')->limit(3)->get()
            ->map(fn (Event $e) => [
                'id' => (int) $e->id,
                'slug' => (string) $e->slug,
                'title' => (string) $e->tr('title'),
                'starts_at' => $e->starts_at?->toAtomString(),
                'status' => (string) $e->status,
                'url' => lroute('events.show', $e),
            ]);

        return response()->json(['data' => [
            'featured_routes' => $cards(Route::published()->inRandomOrder()->limit(3)),
            'latest_routes' => $cards(Route::published()->orderByDesc('published_at')->orderByDesc('id')->limit(6)),
            'refuges' => RefugeBriefResource::collection(Refuge::where('status', 'published')->with('translations')->inRandomOrder()->limit(3)->get())->resolve($request),
            'collections' => array_map(fn (array $c) => $c + ['url' => lroute('collections.show', ['slug' => $c['slug']])], Collections::homeSeason()),
            'latest_action' => $action ? (new ActionResource($action))->resolve($request) : null,
            'partners' => $partners->map(fn (Organization $o) => [
                'id' => (int) $o->id,
                'slug' => (string) $o->slug,
                'title' => (string) RoutePresenter::plain($o->tr('title')),
                'logo' => Img::media($o->logo, 'medium'),
                'url' => lroute('ecosystem.show', $o),
            ])->values()->all(),
            'upcoming_events' => $events->values()->all(),
            'active_alerts_count' => $hazards->active()->count(),
            /** Editable homepage copy (hero texts etc.) for the current language. */
            'copy' => collect($ids['copy'])->except(['hero_image_id', 'community_image_id'])->all(),
        ]]);
    }
}
