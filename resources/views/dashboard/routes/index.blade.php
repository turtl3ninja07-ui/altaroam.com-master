@php use App\Support\Dashboard\RouteForm; @endphp
<x-dashboard.hub :title="__('dashboard.routes.title')" section="routes" :user="$user">
    <div class="ar-section-head">
        <div>
            <span class="ar-kicker">Routes CMS</span>
            <h1>{{ __('dashboard.routes.title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('dashboard.routes.subtitle') }}</p>
        </div>
        <a class="ar-hero-cta" href="{{ route('dashboard.routes.create') }}">+ {{ __('dashboard.nav.new_route') }}</a>
    </div>

    <div x-data="arRouteList(@js($search))">
        <div class="ar-route-toolbar">
            <input type="search" class="ar-route-search" x-model="q" placeholder="{{ __('dashboard.routes.search') }}" aria-label="{{ __('dashboard.routes.search') }}">
            <div class="ar-filter-pills">
                @foreach (['all', 'published', 'pending', 'draft'] as $key)
                    <a @class(['active' => $status === $key]) href="{{ route('dashboard.routes.index', $key === 'all' ? [] : ['status' => $key]) }}">
                        {{ __("dashboard.status.{$key}") }} <em>{{ $key === 'all' ? $counts['total'] : $counts[$key] }}</em>
                    </a>
                @endforeach
            </div>
        </div>

        @if ($routes->isEmpty())
            <div class="ar-empty">
                <p>{{ __('dashboard.routes.empty') }}</p>
                <a class="ar-hero-cta" href="{{ route('dashboard.routes.create') }}">+ {{ __('dashboard.nav.new_route') }}</a>
            </div>
        @else
            <div class="ar-route-list">
                @foreach ($routes as $route)
                    <article class="ar-route-card" data-route-title="{{ mb_strtolower($route->title) }}">
                        <div>
                            <h3>{{ $route->title }}</h3>
                            <div class="ar-route-meta">
                                @if ($icon = RouteForm::ACTIVITIES[$route->primary_activity] ?? null)
                                    <span class="ar-activity-badge activity-{{ $route->primary_activity }}">{{ $icon }} {{ __("dashboard.activities.{$route->primary_activity}") }}</span>
                                @endif
                                <span class="ar-status-chip status-{{ $route->status }}">{{ __("dashboard.state.{$route->status}") }}</span>
                                <small>{{ __('dashboard.routes.updated', ['date' => $route->updated_at->format('d/m/Y H:i')]) }}</small>
                            </div>
                        </div>
                        <div class="ar-route-actions">
                            @if ($route->status === 'published')
                                <a href="{{ lroute('routes.show', $route) }}" target="_blank" rel="noopener">{{ __('dashboard.routes.view') }}</a>
                            @endif
                            <a class="ar-btn" href="{{ route('dashboard.routes.edit', $route->id) }}">{{ __('dashboard.routes.edit') }}</a>
                        </div>
                    </article>
                @endforeach
                <p class="ar-empty" x-show="visible === 0" x-cloak>{{ __('dashboard.routes.no_match') }}</p>
            </div>
        @endif
    </div>
</x-dashboard.hub>
