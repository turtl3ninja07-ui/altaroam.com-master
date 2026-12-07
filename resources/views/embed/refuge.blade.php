@use('App\Support\RoutePresenter')
@php
    $locale = $options['lang'];
    $title = RoutePresenter::title($refuge->tr('title'));
    $url = lroute('refuges.show', $refuge, $locale);
    $stats = array_filter([
        __('embed.elevation') => $refuge->elevation_m ? number_format((int) $refuge->elevation_m, 0, ',', '.').' m' : RoutePresenter::plain($refuge->elevation_raw),
        __('embed.mountain') => RoutePresenter::plain($refuge->tr('mountain')),
        __('embed.region') => $refuge->region?->tr('name') ?: RoutePresenter::plain($refuge->tr('region_name')),
        __('embed.beds') => RoutePresenter::plain($refuge->beds_raw),
    ], fn ($value) => filled($value));
    $hasMap = $refuge->latitude !== null && $refuge->longitude !== null;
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
        <x-site.map :markers="[['lat' => (float) $refuge->latitude, 'lng' => (float) $refuge->longitude, 'label' => $title, 'type' => 'refuge']]"
                    :zoom="13" :label="__('embed.map_of', ['name' => $title])" class="ar-embed-map" />
    @else
        <p class="ar-embed-empty">{{ __('embed.no_map') }} <a href="{{ $url }}" target="_blank" rel="noopener">{{ __('embed.open_on') }} ↗</a></p>
    @endif
</x-embed.layout>
