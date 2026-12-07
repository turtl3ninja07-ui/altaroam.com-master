{{-- Refuge position: shared map (x-site.map), coordinates and "open in maps" links (app/Services/Osm, altaroam:osm-refuges) --}}
@if ($refuge->latitude !== null && $refuge->longitude !== null)
    @php
        $locLat = (float) $refuge->latitude;
        $locLng = (float) $refuge->longitude;
        $locName = $refuge->tr('title');
        $locCoords = sprintf('%.5F, %.5F', $locLat, $locLng);
        $locDms = function (float $value, string $pos, string $neg): string {
            $abs = abs($value);
            $deg = (int) floor($abs);
            $min = (int) floor(($abs - $deg) * 60);
            $sec = ($abs - $deg - $min / 60) * 3600;

            return sprintf('%d°%02d′%04.1f″%s', $deg, $min, $sec, $value >= 0 ? $pos : $neg);
        };
        $locLinks = [
            'google' => [__('osm.google_maps'), 'https://www.google.com/maps/search/?api=1&query='.sprintf('%.6F,%.6F', $locLat, $locLng)],
            'apple' => [__('osm.apple_maps'), 'https://maps.apple.com/?ll='.sprintf('%.6F,%.6F', $locLat, $locLng).'&q='.rawurlencode($locName)],
            'osm' => [__('osm.osm'), sprintf('https://www.openstreetmap.org/?mlat=%1$.6F&mlon=%2$.6F#map=15/%1$.6F/%2$.6F', $locLat, $locLng)],
            'geo' => [__('osm.geo_app'), sprintf('geo:%1$.6F,%2$.6F?q=%1$.6F,%2$.6F(%3$s)', $locLat, $locLng, rawurlencode($locName))],
        ];
    @endphp
    <section id="location" class="alt-refuge-panel alt-refuge-location">
        <h2 class="alt-refuge-heading">{{ __('osm.location_title') }}</h2>

        {{-- Shared MapLibre map (components/site/map, OpenFreeMap tiles built from OSM data) --}}
        @if (view()->exists('components.site.map'))
            <div class="alt-refuge-location-map">
                <x-site.map :markers="[['lat' => $locLat, 'lng' => $locLng, 'label' => $locName, 'type' => 'refuge']]" :label="__('osm.map_title', ['name' => $locName])" />
            </div>
        @endif

        <div class="alt-refuge-location-meta">
            <div class="alt-refuge-location-coords" x-data="{ copied: false }">
                <span class="alt-refuge-label">{{ __('osm.coordinates') }}</span>
                <strong>{{ $locCoords }}</strong>
                <small>{{ $locDms($locLat, 'N', 'S') }} {{ $locDms($locLng, 'E', 'W') }}</small>
                <button type="button" class="alt-refuge-location-copy"
                        @click="navigator.clipboard?.writeText(@js($locCoords)).then(() => { copied = true; setTimeout(() => copied = false, 1800) })"
                        x-text="copied ? @js(__('osm.copied')) : @js(__('osm.copy'))">{{ __('osm.copy') }}</button>
            </div>
            <div class="alt-refuge-location-links">
                <span class="alt-refuge-label">{{ __('osm.open_in') }}</span>
                <div>
                    @foreach ($locLinks as $key => [$label, $href])
                        <a class="alt-refuge-location-link is-{{ $key }}" href="{{ $href }}" @if ($key !== 'geo') target="_blank" rel="noopener" @endif>{{ $label }} ↗</a>
                    @endforeach
                </div>
            </div>
        </div>

        <p class="alt-refuge-location-source">
            {{ $refuge->coordinates_source === 'manual' ? __('osm.coordinates_manual') : __('osm.coordinates_from_osm') }}
            {{ __('osm.attribution') }}: <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">{{ __('osm.attribution_text') }}</a> ({{ __('osm.attribution_license') }})
        </p>
    </section>
@endif
