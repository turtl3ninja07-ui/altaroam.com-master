{{-- Homepage: seasonal collections in season this month (config/collections.php) + discovery tools --}}
@php
    $seasonCollections = \App\Support\Discovery\Collections::homeSeason();
@endphp
@if ($seasonCollections)
    <section class="ar-home-season" aria-labelledby="ar-home-season-title">
        <div class="ar-v2-container">
            <div class="ar-home-season-head">
                <span>{{ __('collections.this_season') }}</span>
                <h2 id="ar-home-season-title">{{ __('collections.home_title') }}</h2>
                <p>{{ __('collections.home_text') }}</p>
            </div>
            <div class="ar-home-season-grid">
                @foreach ($seasonCollections as $collection)
                    <a class="ar-home-season-card" href="{{ lroute('collections.show', ['slug' => $collection['slug']]) }}">
                        <span class="ar-home-season-icon" aria-hidden="true">{{ $collection['icon'] ?? '✦' }}</span>
                        <strong>{{ $collection['title'] }}</strong>
                        <small>{{ trans_choice('regions.routes_count', $collection['count'], ['count' => $collection['count']]) }}</small>
                    </a>
                @endforeach
            </div>
            <div class="ar-home-season-links">
                <a href="{{ lroute('collections.index') }}">{{ __('collections.all') }} →</a>
                <a href="{{ lroute('regions.index') }}">{{ __('discovery.regions') }} →</a>
                <a href="{{ lroute('nearby') }}">{{ __('discovery.nearby') }} →</a>
                <a href="{{ lroute('trips.plan') }}">{{ __('discovery.planner') }} →</a>
            </div>
        </div>
    </section>
@endif
