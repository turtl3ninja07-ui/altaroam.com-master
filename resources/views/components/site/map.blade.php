{{-- Shared MapLibre map (OpenFreeMap "liberty", tilted like map.scan2order.gr) with hillshade/3D terrain.
     Give it a GeoJSON url (may include an elevation "profile") or inline markers [['lat','lng','label','type','popup']].
     Optional `photos`: GeoJSON url of community photos → toggleable photo layer; a click dispatches window "ar-photo-open" {id}.
     map-id: target of the window "ar-map-load" event (swaps the data); pick: dispatches "ar-map-pick" on clicks;
     center: [lat, lng, zoom] shows the map even without features;
     compact: for narrow maps; keeps the track clear of the buttons and, on phones, folds the credits behind their (i) button. --}}
@props(['url' => null, 'markers' => [], 'zoom' => null, 'height' => null, 'label' => null, 'profile' => true, 'photos' => null, 'mapId' => null, 'pick' => false, 'center' => null, 'compact' => false])
<div {{ $attributes->merge(['class' => 'ar-map-wrap']) }}
     x-data="arMap(@js(array_filter(['url' => $url, 'markers' => $markers ?: null, 'zoom' => $zoom, 'photosUrl' => $photos, 'labels' => ['rotate' => __('maps.rotate'), 'photos' => __('maps.photos')], 'id' => $mapId, 'pick' => $pick ?: null, 'compact' => $compact ?: null, 'center' => $center ? ['lat' => $center[0], 'lng' => $center[1], 'zoom' => $center[2] ?? 6] : null], fn ($v) => $v !== null)))">
    <div class="ar-map" @if ($height) style="--ar-map-height: {{ $height }}" @endif>
        <div class="ar-map-canvas" x-ref="canvas" role="region" aria-label="{{ $label ?? __('routes.section_map') }}" x-show="!failed"></div>
        <p class="ar-map-fallback" x-show="failed" x-cloak>{{ __('maps.unavailable') }}</p>
    </div>

    @if ($profile && $url)
        <figure class="ar-elev" x-show="profile.length" x-cloak>
            <figcaption class="ar-elev-head">
                <strong>{{ __('maps.elevation') }}</strong>
                <span>↗ ≈ <b x-text="chart.ascent.toLocaleString()"></b> m</span>
                <span>{{ __('maps.lowest') }} <b x-text="chart.min.toLocaleString()"></b> m</span>
                <span>{{ __('maps.highest') }} <b x-text="chart.max.toLocaleString()"></b> m</span>
                <span><b x-text="chart.km.toFixed(1)"></b> {{ __('maps.km') }}</span>
            </figcaption>
            <div class="ar-elev-plot" @mousemove="hoverAt($event)" @touchmove.passive="hoverAt($event)" @mouseleave="hoverEnd()" @touchend="hoverEnd()">
                <svg viewBox="0 0 1000 200" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="ar-elev-fill" x1="0" x2="0" y1="0" y2="1">
                            <stop offset="0" stop-color="#ff6b00" stop-opacity=".45" />
                            <stop offset="1" stop-color="#ff6b00" stop-opacity=".03" />
                        </linearGradient>
                    </defs>
                    <path :d="chart.area" fill="url(#ar-elev-fill)" />
                    <path :d="chart.line" fill="none" stroke="#ff6b00" stroke-width="2.5" vector-effect="non-scaling-stroke" />
                </svg>
                <template x-if="hover">
                    <div>
                        <span class="ar-elev-cursor" :style="`left:${hover.left}%`"></span>
                        <span class="ar-elev-dot" :style="`left:${hover.left}%;top:${hover.top}%`"></span>
                        <span class="ar-elev-tip" :class="{ 'is-right': hover.left > 70 }" :style="`left:${hover.left}%`"
                              x-text="`${hover.ele.toLocaleString()} m · ${hover.km.toFixed(1)} {{ __('maps.km') }}`"></span>
                    </div>
                </template>
            </div>
        </figure>
    @endif
</div>
