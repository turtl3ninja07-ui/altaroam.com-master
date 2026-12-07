@use('App\Support\RoutePresenter')
@use('App\Support\Discovery\JsonLd')
@php
    $image = RoutePresenter::imageUrl($collection['model']?->thumbnail) ?? RoutePresenter::imageUrl($routes->first(fn ($r) => $r->thumbnail)?->thumbnail);
    $months = collect($collection['months'])->map(fn ($m) => \Illuminate\Support\Carbon::create(2000, $m, 1)->locale(app()->getLocale())->isoFormat('MMMM'));
@endphp
<x-layouts.site
    :title="$collection['title']"
    :description="$collection['intro'] ?: __('collections.index_description')"
    :og-image="$image"
    :noindex="$routes->isEmpty()"
    body-class="page ar-disc-page ar-collection-page">
    @if ($routes->isNotEmpty())
        @push('jsonld')
            {!! JsonLd::collection($routes) !!}
        @endpush
    @endif
    <div class="ar-disc">
        <header @class(['ar-disc-hero', 'has-image' => $image]) @if ($image) style="--ar-hero: url('{{ $image }}')" @endif>
            <a class="ar-disc-back" href="{{ lroute('collections.index') }}">← {{ __('collections.all') }}</a>
            <span class="ar-disc-kicker">
                @if ($inSeason){{ __('collections.this_season') }}@elseif ($collection['type'] === 'seasonal' && $months->isNotEmpty()){{ $months->implode(' · ') }}@else{{ __('collections.kicker') }}@endif
            </span>
            <h1>@if ($collection['icon'])<span aria-hidden="true">{{ $collection['icon'] }}</span> @endif{{ $collection['title'] }}</h1>
            @if ($collection['intro'])
                <p class="ar-disc-lead">{{ $collection['intro'] }}</p>
            @endif
            @if ($collection['type'] === 'seasonal')
                <p class="ar-disc-muted">{{ __('collections.auto_note') }}</p>
            @endif
        </header>

        @if ($routes->isEmpty())
            <p class="ar-disc-empty">{{ __('collections.no_routes') }}</p>
        @else
            <section class="ar-disc-section">
                <h2>{{ trans_choice('regions.routes_count', $routes->count(), ['count' => $routes->count()]) }}</h2>
                <div class="alt-routes-grid ar-disc-routes">
                    @foreach ($routes as $route)
                        @include('routes.partials.card', ['route' => $route, 'eager' => $loop->first])
                    @endforeach
                </div>
            </section>
        @endif

        @if ($others->isNotEmpty())
            <section class="ar-disc-section">
                <h2>{{ __('collections.more') }}</h2>
                <div class="ar-disc-chips">
                    @foreach ($others as $other)
                        <a class="ar-disc-chip" href="{{ lroute('collections.show', ['slug' => $other['slug']]) }}">@if ($other['icon']){{ $other['icon'] }} @endif{{ $other['title'] }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        @include('discovery.partials.explore')
    </div>
</x-layouts.site>
