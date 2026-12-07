{{-- #nearby: other routes starting close by, refuges near the track, closest villages and points of interest (App\Support\Discovery\Nearby) --}}
@php
    $nearby = ($isPreview ?? false) ? null : \App\Support\Discovery\Nearby::forRoute($trail);
    $nearbyKm = fn ($km) => \App\Support\Discovery\Nearby::formatKm((float) $km);
@endphp
@if ($nearby && ($nearby['routes']->isNotEmpty() || $nearby['refuges']->isNotEmpty() || $nearby['villages'] || $nearby['pois']->isNotEmpty()))
    <section id="nearby" class="ar-v3-section ar-route-nearby">
        <h2>{{ __('nearby.route_title') }}</h2>

        @if ($nearby['routes']->isNotEmpty())
            <div class="ar-nature-block">
                <h3>{{ __('nearby.route_routes', ['km' => \App\Support\Discovery\Nearby::ROUTE_RADIUS]) }}</h3>
                <div class="ar-disc-list">
                    @foreach ($nearby['routes'] as $other)
                        <a class="ar-disc-row" href="{{ lroute('routes.show', $other) }}">
                            <span class="ar-disc-row-icon" aria-hidden="true">↟</span>
                            <span class="ar-disc-row-body">
                                <strong>{{ \App\Support\RoutePresenter::title($other->tr('title')) }}</strong>
                                <small>{{ collect([
                                    $other->distance_km ? \App\Support\Discovery\RegionPage::km($other->distance_km).' km' : null,
                                    $other->difficulty ? __("common.difficulty.{$other->difficulty}") : null,
                                ])->filter()->implode(' · ') }}</small>
                            </span>
                            <span class="ar-disc-row-km">{{ $nearbyKm($other->away_km) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($nearby['refuges']->isNotEmpty())
            <div class="ar-nature-block">
                <h3>{{ __('nearby.route_refuges', ['km' => \App\Support\Discovery\Nearby::REFUGE_RADIUS]) }}</h3>
                <div class="ar-disc-list">
                    @foreach ($nearby['refuges'] as $refuge)
                        <a class="ar-disc-row" href="{{ lroute('refuges.show', $refuge) }}">
                            <span class="ar-disc-row-icon" aria-hidden="true">⌂</span>
                            <span class="ar-disc-row-body">
                                <strong>{{ $refuge->tr('title') }}</strong>
                                <small>{{ collect([$refuge->tr('mountain'), $refuge->elevation_m ? number_format($refuge->elevation_m, 0, ',', '.').' m' : null])->filter()->implode(' · ') }}</small>
                            </span>
                            <span class="ar-disc-row-km">{{ $nearbyKm($refuge->away_km) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($nearby['villages'] || $nearby['pois']->isNotEmpty())
            <div class="ar-nature-block">
                <h3>{{ __('nearby.route_places') }}</h3>
                <div class="ar-disc-chips">
                    @foreach ($nearby['villages'] as $village)
                        <span class="ar-disc-chip">⌖ {{ \App\Support\Discovery\Nearby::villageName($village) }} · {{ $nearbyKm($village['km']) }}</span>
                    @endforeach
                    @foreach ($nearby['pois'] as $poi)
                        <a class="ar-disc-chip" href="{{ $poi->osmUrl() }}" target="_blank" rel="noopener">
                            {{ $poi->displayName() }}@if ($poi->ele) · {{ number_format($poi->ele, 0, ',', '.') }} m @endif · {{ $nearbyKm($poi->away_km) }}
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <p class="ar-route-nearby-links">
            <a href="{{ lroute('trips.plan', ['add' => 'r'.$trail->id]) }}">⇢ {{ __('nearby.add_to_trip') }}</a>
            @if ($trail->start_lat && $trail->start_lng)
                <a href="{{ lroute('nearby', ['lat' => round($trail->start_lat, 5), 'lng' => round($trail->start_lng, 5)]) }}">◎ {{ __('nearby.explore_around') }}</a>
            @endif
        </p>
    </section>
@endif
