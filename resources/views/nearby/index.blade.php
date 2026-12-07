@php
    $config = [
        'endpoint' => lroute('nearby.data'),
        'radius' => $radius,
        'labels' => [
            'locating' => __('nearby.locating'),
            'denied' => __('nearby.denied'),
            'unsupported' => __('nearby.unsupported'),
            'error' => __('nearby.error'),
        ],
    ];
@endphp
<x-layouts.site
    :title="__('nearby.title')"
    :description="__('nearby.description')"
    body-class="page ar-disc-page ar-nearby-page">
    <div class="ar-disc" x-data="arNearby(@js($config))">
        <header class="ar-disc-hero">
            <span class="ar-disc-kicker">{{ __('nearby.kicker') }}</span>
            <h1>{{ __('nearby.title') }}</h1>
            <p>{{ __('nearby.description') }}</p>

            <div class="ar-nearby-controls">
                <button type="button" class="ar-disc-btn" @click="locate()" :disabled="busy">
                    <span aria-hidden="true">◎</span> {{ __('nearby.use_location') }}
                </button>
                <label class="ar-nearby-radius">
                    <span>{{ __('nearby.radius') }}</span>
                    <select x-model.number="radius" @change="refresh()">
                        @foreach ($radii as $km)
                            <option value="{{ $km }}" @selected($km === $radius)>{{ $km }} km</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p class="ar-disc-muted">{{ __('nearby.pick_hint') }}</p>
            <p class="ar-nearby-status" role="status" aria-live="polite" x-text="status" x-show="status" x-cloak></p>
        </header>

        <section class="ar-disc-section">
            <x-site.map map-id="nearby" :pick="true" :center="[38.6, 23.2, 5.6]" :profile="false" height="480px" :label="__('nearby.map_label')" />
            <ul class="ar-map-legend">
                <li><i style="background:#7c3aed"></i>{{ __('nearby.you_are_here') }}</li>
                <li><i style="background:#22c55e"></i>{{ __('nearby.routes') }}</li>
                <li><i style="background:#ff6b00"></i>{{ __('nearby.refuges') }}</li>
                <li><i style="background:#0ea5e9"></i>{{ __('nearby.water') }}</li>
            </ul>
        </section>

        <template x-if="loaded">
            <div class="ar-nearby-results">
                <section class="ar-disc-section">
                    <h2>{{ __('nearby.routes') }} <small x-text="`(${routes.length})`"></small></h2>
                    <p class="ar-disc-empty" x-show="!routes.length">{{ __('nearby.no_routes') }}</p>
                    <div class="ar-disc-list">
                        <template x-for="route in routes" :key="route.id">
                            <a class="ar-disc-row" :href="route.url">
                                <img class="ar-disc-row-thumb" :src="route.image" alt="" loading="lazy" x-show="route.image">
                                <span class="ar-disc-row-body">
                                    <strong x-text="route.title"></strong>
                                    <small x-text="[route.distance_km ? route.distance_km + ' km' : null, route.ascent_m ? '↗ ' + route.ascent_m + ' m' : null, route.difficulty].filter(Boolean).join(' · ')"></small>
                                </span>
                                <span class="ar-disc-row-km" x-text="km(route.away_km)"></span>
                            </a>
                        </template>
                    </div>
                </section>

                <section class="ar-disc-section">
                    <h2>{{ __('nearby.refuges') }} <small x-text="`(${refuges.length})`"></small></h2>
                    <p class="ar-disc-empty" x-show="!refuges.length">{{ __('nearby.no_refuges') }}</p>
                    <div class="ar-disc-list">
                        <template x-for="refuge in refuges" :key="refuge.id">
                            <a class="ar-disc-row" :href="refuge.url">
                                <span class="ar-disc-row-icon" aria-hidden="true">⌂</span>
                                <span class="ar-disc-row-body">
                                    <strong x-text="refuge.title"></strong>
                                    <small x-text="[refuge.mountain, refuge.elevation_m ? refuge.elevation_m + ' m' : null].filter(Boolean).join(' · ')"></small>
                                </span>
                                <span class="ar-disc-row-km" x-text="km(refuge.away_km)"></span>
                            </a>
                        </template>
                    </div>
                </section>

                <section class="ar-disc-section" x-show="water.length">
                    <h2>{{ __('nearby.water') }} <small x-text="`(${water.length})`"></small></h2>
                    <div class="ar-disc-list">
                        <template x-for="point in water" :key="point.id">
                            <a class="ar-disc-row" :href="`https://www.openstreetmap.org/?mlat=${point.lat}&mlon=${point.lng}#map=16/${point.lat}/${point.lng}`" target="_blank" rel="noopener">
                                <span class="ar-disc-row-icon" aria-hidden="true">💧</span>
                                <span class="ar-disc-row-body"><strong x-text="point.title"></strong></span>
                                <span class="ar-disc-row-km" x-text="km(point.away_km)"></span>
                            </a>
                        </template>
                    </div>
                </section>
            </div>
        </template>

        <noscript><p class="ar-disc-empty">{{ __('nearby.noscript') }}</p></noscript>

        @include('discovery.partials.explore')
    </div>
</x-layouts.site>
