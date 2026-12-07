@use('App\Support\RoutePresenter')
<x-layouts.site
    :title="__('regions.title')"
    :description="__('regions.index_description')"
    body-class="page ar-disc-page ar-regions-index">
    <div class="ar-disc">
        <header class="ar-disc-hero">
            <span class="ar-disc-kicker">{{ __('regions.kicker') }}</span>
            <h1>{{ __('regions.index_title') }}</h1>
            <p>{{ __('regions.index_description') }}</p>
        </header>

        @if ($regions->isEmpty())
            <p class="ar-disc-empty">{{ __('regions.empty') }}</p>
        @else
            <div class="ar-disc-cards">
                @foreach ($regions as $region)
                    @php $image = RoutePresenter::imageUrl($region->hero, 'medium_large'); @endphp
                    <a class="ar-disc-card" href="{{ lroute('regions.show', ['region' => $region->slug]) }}">
                        @if ($image)
                            <img src="{{ $image }}" alt="" loading="lazy" decoding="async">
                        @endif
                        <span class="ar-disc-card-body">
                            <strong>{{ __('regions.hiking_in', ['region' => $region->tr('name')]) }}</strong>
                            <small>{{ trans_choice('regions.routes_count', $region->routes_count, ['count' => $region->routes_count]) }}</small>
                        </span>
                    </a>
                @endforeach
            </div>
        @endif

        @include('discovery.partials.explore')
    </div>
</x-layouts.site>
