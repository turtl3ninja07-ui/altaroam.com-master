<x-dashboard.hub :title="__('community.dashboard.saved_title')" section="saved" :user="$user">
    <div class="ar-hub-hero">
        <div>
            <span class="ar-kicker">{{ __('community.dashboard.kicker') }}</span>
            <h1>{{ __('community.dashboard.saved_title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('community.dashboard.saved_subtitle') }}</p>
        </div>
        <div class="ar-hub-hero-actions">
            <a class="ar-hero-cta" href="{{ lroute('routes.index') }}">{{ __('community.dashboard.find_route') }} →</a>
        </div>
    </div>

    @if ($routes->isEmpty())
        <p class="ar-hub-empty">{{ __('community.dashboard.saved_empty') }}</p>
    @else
        <div class="ar-saved-grid alt-routes-grid-section" x-data>
            @foreach ($routes as $route)
                @include('routes.partials.card', ['route' => $route, 'eager' => false])
            @endforeach
        </div>
    @endif

    <section class="ar-hub-card">
        <span class="ar-kicker">{{ __('community.dashboard.regions_kicker') }}</span>
        <h2>{{ __('community.dashboard.regions_title') }}</h2>
        <p>{{ __('community.dashboard.regions_text') }}</p>
        @if ($regions->isEmpty())
            <p class="ar-hub-empty">—</p>
        @else
            <div class="ar-region-follows">
                @foreach ($regions as $region)
                    @include('community.follow-button', ['region' => $region])
                @endforeach
            </div>
        @endif
    </section>
</x-dashboard.hub>
