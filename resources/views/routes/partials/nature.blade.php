{{-- #nature: peaks / POIs, water points and protected areas along the route (OpenStreetMap pipeline, app/Services/Osm) --}}
@php
    $natureLocale = app()->getLocale();
    $natureKm = fn (int|float $metres) => number_format($metres / 1000, 1, $natureLocale === 'el' ? ',' : '.', '');
    $natureMap = fn ($lat, $lng) => sprintf('https://www.openstreetmap.org/?mlat=%1$.6F&mlon=%2$.6F#map=16/%1$.6F/%2$.6F', $lat, $lng);

    $naturePois = \App\Models\RoutePoi::where('route_id', $trail->id)->orderBy('distance_along_m')->limit(60)->get();
    $natureWater = \App\Models\WaterPoint::where('route_id', $trail->id)->where('status', 'published')
        ->orderBy('sort')->orderBy('title')->limit(50)->get();
    $natureAreas = \App\Models\ProtectedArea::query()
        ->join('protected_area_route', 'protected_area_route.protected_area_id', '=', 'protected_areas.id')
        ->where('protected_area_route.route_id', $trail->id)
        ->orderByRaw("FIELD(kind, 'national_park', 'protected_area', 'nature_reserve')")->orderBy('name')
        ->get(['protected_areas.id', 'name', 'name_en', 'kind', 'designation', 'wikidata', 'website', 'osm_type', 'osm_id', 'protected_area_route.matched_by']);

    $natureFromOsm = $naturePois->isNotEmpty() || $natureAreas->isNotEmpty() || $natureWater->contains('source', 'osm');
    $natureIcons = [
        'peak' => '▲', 'saddle' => '⌒', 'mountain_pass' => '⇄', 'viewpoint' => '◉', 'cave_entrance' => '◗',
        'alpine_hut' => '⌂', 'wilderness_hut' => '⌂',
    ];
    $natureVisible = 8;
@endphp
@if ($naturePois->isNotEmpty() || $natureWater->isNotEmpty() || $natureAreas->isNotEmpty())
    <section id="nature" class="ar-v3-section ar-v3-nature" x-data="{ allPois: false, allWater: false }">
        <span class="ar-v3-nature-kicker">{{ __('osm.nature_kicker') }}</span>
        <h2>{{ __('osm.nature_title') }}</h2>
        <p class="ar-v3-nature-intro">{{ __('osm.nature_text') }}</p>

        @if ($natureAreas->isNotEmpty())
            <div class="ar-nature-block ar-nature-protected">
                <h3>{{ __('osm.protected_title') }}</h3>
                <p class="ar-nature-lead">{{ $natureAreas->every(fn ($a) => $a->matched_by === 'start') ? __('osm.protected_start') : __('osm.protected_text') }}</p>
                <div class="ar-nature-areas">
                    @foreach ($natureAreas as $area)
                        <a class="ar-nature-area ar-nature-area-{{ $area->kind }}" href="{{ $area->osmUrl() }}" target="_blank" rel="noopener">
                            <span class="ar-nature-area-icon" aria-hidden="true">{{ $area->kind === 'national_park' ? '✦' : '❦' }}</span>
                            <span class="ar-nature-area-copy">
                                <strong>{{ $area->displayName() }}</strong>
                                <small>{{ $area->designation ?: __("osm.kinds.{$area->kind}") }}</small>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($naturePois->isNotEmpty())
            <div class="ar-nature-block">
                <h3>{{ __('osm.pois_title') }}</h3>
                <ol class="ar-nature-list">
                    @foreach ($naturePois as $poi)
                        @php $label = __("osm.types.{$poi->type}"); @endphp
                        <li class="ar-nature-item ar-nature-{{ $poi->type }}" @if ($loop->index >= $natureVisible) x-show="allPois" x-cloak @endif>
                            <span class="ar-nature-icon" aria-hidden="true">{{ $natureIcons[$poi->type] ?? '•' }}</span>
                            <div class="ar-nature-body">
                                <strong>{{ $poi->displayName() ?: $label }}</strong>
                                <span>
                                    {{ $label }}@if ($poi->ele) · {{ __('osm.ele', ['m' => number_format($poi->ele, 0, ',', '.')]) }}@endif
                                    @if ($poi->distance_from_track_m > 120) · {{ __('osm.off_track', ['m' => $poi->distance_from_track_m]) }}@endif
                                </span>
                            </div>
                            <a class="ar-nature-km" href="{{ $natureMap($poi->lat, $poi->lng) }}" target="_blank" rel="noopener" title="{{ __('osm.show_on_map') }}">{{ __('osm.km', ['km' => $natureKm($poi->distance_along_m)]) }}</a>
                        </li>
                    @endforeach
                </ol>
                @if ($naturePois->count() > $natureVisible)
                    <button type="button" class="ar-nature-more" x-show="!allPois" @click="allPois = true">{{ __('osm.more', ['count' => $naturePois->count() - $natureVisible]) }}</button>
                @endif
            </div>
        @endif

        @if ($natureWater->isNotEmpty())
            <div class="ar-nature-block ar-nature-water">
                <h3>{{ __('osm.water_title') }}</h3>
                <ol class="ar-nature-list">
                    @foreach ($natureWater as $point)
                        @php
                            $type = (string) $point->point_type;
                            $typeLabel = \Illuminate\Support\Facades\Lang::has("osm.types.{$type}") ? __("osm.types.{$type}") : null;
                            // OSM points without a name carry the Greek type label as title
                            $name = $typeLabel && $point->title === __("osm.types.{$type}", [], 'el') ? $typeLabel : $point->title;
                        @endphp
                        <li class="ar-nature-item ar-nature-water-item" @if ($loop->index >= $natureVisible) x-show="allWater" x-cloak @endif>
                            <span class="ar-nature-icon" aria-hidden="true">💧</span>
                            <div class="ar-nature-body">
                                <strong>{{ $name }}</strong>
                                @if ($typeLabel && $name !== $typeLabel)
                                    <span>{{ $typeLabel }}</span>
                                @elseif (! $typeLabel && filled($type))
                                    <span>{{ $type }}</span>
                                @endif
                            </div>
                            @if ($point->latitude !== null && $point->longitude !== null)
                                <a class="ar-nature-km" href="{{ $natureMap($point->latitude, $point->longitude) }}" target="_blank" rel="noopener" title="{{ __('osm.show_on_map') }}">
                                    {{ $point->source === 'osm' ? __('osm.km', ['km' => $natureKm($point->sort)]) : __('osm.map') }}
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ol>
                @if ($natureWater->count() > $natureVisible)
                    <button type="button" class="ar-nature-more" x-show="!allWater" @click="allWater = true">{{ __('osm.more', ['count' => $natureWater->count() - $natureVisible]) }}</button>
                @endif
                <p class="ar-nature-hint">ⓘ {{ __('osm.water_hint') }}</p>
            </div>
        @endif

        @if ($natureFromOsm)
            <p class="ar-nature-attribution">
                {{ __('osm.attribution') }}: <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">{{ __('osm.attribution_text') }}</a>
                ({{ __('osm.attribution_license') }})
            </p>
        @endif
    </section>
@endif
