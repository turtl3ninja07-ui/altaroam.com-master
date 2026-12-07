@use('App\Support\Discovery\RegionPage')
@php
    $locale = app()->getLocale();
    $shareUrl = lroute('trips.show', $trip);
    $nights = collect($plan['days'])->sum(fn ($d) => collect($d['items'])->where('type', 'refuge')->count());
    $dayDate = fn (int $n) => $trip->starts_on?->copy()->addDays($n - 1)->locale($locale)->isoFormat('dddd D MMMM');
    $author = $trip->user?->display_name ?: $trip->user?->username;
@endphp
<x-layouts.site
    :title="$trip->title"
    :description="__('trips.show_description', ['days' => count($plan['days']), 'km' => RegionPage::km($plan['distance_km'])])"
    :noindex="true"
    body-class="page ar-disc-page ar-trip-page">
    <div class="ar-disc ar-trip">
        <header class="ar-disc-hero">
            <span class="ar-disc-kicker">{{ __('trips.kicker') }}@if ($author) · {{ __('trips.by', ['name' => $author]) }}@endif</span>
            <h1>{{ $trip->title }}</h1>
            <ul class="ar-disc-stats">
                <li><strong>{{ count($plan['days']) }}</strong><span>{{ __('trips.stat_days') }}</span></li>
                @if ($plan['distance_km'] > 0)
                    <li><strong>{{ RegionPage::km($plan['distance_km']) }}</strong><span>km</span></li>
                @endif
                @if ($plan['ascent_m'] > 0)
                    <li><strong>{{ number_format($plan['ascent_m'], 0, ',', '.') }}</strong><span>{{ __('trips.stat_ascent') }}</span></li>
                @endif
                @if ($nights)
                    <li><strong>{{ $nights }}</strong><span>{{ __('trips.stat_nights') }}</span></li>
                @endif
            </ul>
            @if ($trip->starts_on)
                <p class="ar-disc-muted">{{ __('trips.starts', ['date' => $trip->starts_on->copy()->locale($locale)->isoFormat('D MMMM YYYY')]) }}</p>
            @endif
            <div class="ar-disc-actions ar-no-print">
                @if ($plan['routes']->isNotEmpty())
                    <a class="ar-disc-btn" href="{{ lroute('trips.gpx', $trip) }}" download>{{ __('trips.download_gpx') }}</a>
                @endif
                <button type="button" class="ar-disc-btn is-ghost" onclick="window.print()">{{ __('trips.print') }}</button>
                <button type="button" class="ar-disc-btn is-ghost" x-data="arCopy(@js($shareUrl))" @click="copy()">
                    <span x-show="!copied">{{ __('trips.copy_link') }}</span><span x-show="copied" x-cloak>{{ __('trips.copied') }}</span>
                </button>
                @if ($isOwner)
                    <a class="ar-disc-btn is-ghost" href="{{ lroute('trips.plan', ['trip' => $trip->share_token]) }}">{{ __('trips.edit') }}</a>
                @endif
            </div>
        </header>

        @if (filled($trip->notes))
            <section class="ar-disc-panel">
                <h2>{{ __('trips.notes') }}</h2>
                <p>{!! nl2br(e($trip->notes)) !!}</p>
            </section>
        @endif

        <section class="ar-disc-section ar-trip-map">
            <h2>{{ __('trips.map_title') }}</h2>
            <x-site.map :url="lroute('trips.map', $trip)" :profile="false" height="480px" :label="__('trips.map_title')" />
        </section>

        <section class="ar-disc-section">
            <h2>{{ __('trips.itinerary') }}</h2>
            <ol class="ar-trip-days">
                @foreach ($plan['days'] as $day)
                    <li class="ar-trip-day">
                        <header>
                            <span class="ar-plan-day-dot" style="background: {{ $day['color'] }}"></span>
                            <h3>{{ __('trips.day_n', ['n' => $day['number']]) }}@if ($trip->starts_on) <small>· {{ $dayDate($day['number']) }}</small>@endif</h3>
                            @if ($day['distance_km'] > 0)
                                <span class="ar-plan-day-stats">{{ RegionPage::km($day['distance_km']) }} km · ↗ {{ number_format($day['ascent_m'], 0, ',', '.') }} m</span>
                            @endif
                        </header>
                        @if (empty($day['items']))
                            <p class="ar-disc-muted">{{ __('trips.rest_day') }}</p>
                        @else
                            <ol class="ar-plan-items">
                                @foreach ($day['items'] as $item)
                                    <li @class(['ar-plan-item', 'is-'.$item['type']])>
                                        <span class="ar-plan-item-body">
                                            <a href="{{ $item['url'] }}">@if ($item['type'] === 'refuge')⌂ @endif{{ $item['title'] }}</a>
                                            <small>
                                                @if ($item['type'] === 'route')
                                                    {{ collect([
                                                        $item['distance_km'] !== null ? RegionPage::km($item['distance_km']).' km' : null,
                                                        $item['ascent_m'] !== null ? '↗ '.number_format($item['ascent_m'], 0, ',', '.').' m' : null,
                                                        $item['max_ele'] ? __('trips.max_ele', ['m' => number_format($item['max_ele'], 0, ',', '.')]) : null,
                                                        $item['difficulty'], $item['duration'],
                                                    ])->filter()->implode(' · ') }}
                                                @else
                                                    {{ collect([__('trips.night_at'), $item['mountain'], $item['elevation_m'] ? number_format($item['elevation_m'], 0, ',', '.').' m' : null])->filter()->implode(' · ') }}
                                                @endif
                                            </small>
                                            @if (filled($item['note']))
                                                <em>{{ $item['note'] }}</em>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </li>
                @endforeach
            </ol>
            <p class="ar-disc-muted ar-print-only">{{ $shareUrl }}</p>
        </section>

        <div class="ar-no-print">
            @include('discovery.partials.explore')
        </div>
    </div>
</x-layouts.site>
