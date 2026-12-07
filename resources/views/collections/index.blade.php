@use('App\Support\RoutePresenter')
<x-layouts.site
    :title="__('collections.title')"
    :description="__('collections.index_description')"
    body-class="page ar-disc-page ar-collections-index">
    <div class="ar-disc">
        <header class="ar-disc-hero">
            <span class="ar-disc-kicker">{{ __('collections.kicker') }}</span>
            <h1>{{ __('collections.index_title') }}</h1>
            <p>{{ __('collections.index_description') }}</p>
        </header>

        @if ($collections->isEmpty())
            <p class="ar-disc-empty">{{ __('collections.empty') }}</p>
        @else
            <div class="ar-disc-cards">
                @foreach ($collections as $collection)
                    @php $image = RoutePresenter::imageUrl($collection['model']?->thumbnail, 'medium_large'); @endphp
                    <a @class(['ar-disc-card', 'is-season' => $collection['in_season']]) href="{{ lroute('collections.show', ['slug' => $collection['slug']]) }}">
                        @if ($image)
                            <img src="{{ $image }}" alt="" loading="lazy" decoding="async">
                        @endif
                        <span class="ar-disc-card-body">
                            @if ($collection['in_season'])
                                <em class="ar-disc-badge">{{ __('collections.this_season') }}</em>
                            @endif
                            <strong>@if ($collection['icon'])<span aria-hidden="true">{{ $collection['icon'] }}</span> @endif{{ $collection['title'] }}</strong>
                            <small>{{ trans_choice('regions.routes_count', $collection['count'], ['count' => $collection['count']]) }}</small>
                        </span>
                    </a>
                @endforeach
            </div>
        @endif

        @include('discovery.partials.explore')
    </div>
</x-layouts.site>
