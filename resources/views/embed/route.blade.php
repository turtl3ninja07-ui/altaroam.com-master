@use('App\Support\RoutePresenter')
@php
    $locale = $options['lang'];
    $title = RoutePresenter::title($trail->tr('title'));
    $url = lroute('routes.show', $trail, $locale);
    $stats = array_filter([
        __('embed.distance') => $trail->distance_km ? rtrim(rtrim(number_format((float) $trail->distance_km, 1, $locale === 'el' ? ',' : '.', ''), '0'), ',.').' km' : RoutePresenter::stat($trail->tr('distance_raw'), 'km'),
        __('embed.duration') => RoutePresenter::stat($trail->tr('duration_raw'), 'h'),
        __('embed.ascent') => $trail->ascent_m ? '↗ '.number_format((int) $trail->ascent_m, 0, ',', '.').' m' : RoutePresenter::stat($trail->tr('elevation_raw'), 'm'),
        __('embed.difficulty') => $trail->difficulty ? __("common.difficulty.{$trail->difficulty}") : $trail->tr('difficulty_raw'),
    ], fn ($value) => filled($value));
@endphp
<x-embed.layout :title="$title" :theme="$options['theme']" :canonical="$url">
    <header class="ar-embed-head">
        <a class="ar-embed-brand" href="{{ lroute('home', [], $locale) }}" target="_blank" rel="noopener" aria-label="AltaRoam"><span>Alta</span>Roam</a>
        <h1 class="ar-embed-title" title="{{ $title }}">{{ $title }}</h1>
        <a class="ar-embed-open" href="{{ $url }}" target="_blank" rel="noopener">{{ __('embed.open_on') }} <span aria-hidden="true">↗</span></a>
    </header>

    @if ($stats)
        <dl class="ar-embed-stats">
            @foreach ($stats as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
    @endif

    @if ($hasMap)
        <x-site.map :url="$mapUrl" :profile="$options['profile']" :label="__('embed.map_of', ['name' => $title])" class="ar-embed-map" />
    @else
        <p class="ar-embed-empty">{{ __('embed.no_map') }} <a href="{{ $url }}" target="_blank" rel="noopener">{{ __('embed.open_on') }} ↗</a></p>
    @endif
</x-embed.layout>
