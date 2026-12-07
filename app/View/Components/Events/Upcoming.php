<?php

namespace App\View\Components\Events;

use App\Models\Event;
use App\Models\Route;
use App\Support\Perf\Cached;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/** "Upcoming events on this route" block on route pages. */
class Upcoming extends Component
{
    public Collection $events;

    public function __construct(public Route $route, public int $limit = 3)
    {
        // Route ids with upcoming published events (cached; most routes have none → no query)
        $routeIds = Cached::remember('events.route_ids', 600, fn () => Event::query()->where('status', 'published')
            ->where('starts_at', '>=', now())->whereNotNull('route_id')->distinct()->pluck('route_id')->map(fn ($id) => (int) $id)->all());
        $this->events = ! in_array($route->id, $routeIds, true) ? collect() : Event::query()->where('status', 'published')->where('route_id', $route->id)
            ->where('starts_at', '>=', now())
            ->with(['translations', 'organization.translations'])
            ->orderBy('starts_at')->limit($limit)->get();
    }

    public function shouldRender(): bool
    {
        return $this->events->isNotEmpty();
    }

    public function render(): View
    {
        return view('components.events.upcoming');
    }
}
