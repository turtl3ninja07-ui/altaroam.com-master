@use('App\Support\RoutePresenter')
@use('App\Support\Discovery\RegionPage')
@use('App\Support\Discovery\JsonLd')
@php
    $name = $region->tr('name');
    $title = $region->tr('seo_title') ?: __('regions.hiking_in', ['region' => $name]);
    $intro = $region->tr('intro');
    $introPlain = RoutePresenter::plain(strip_tags((string) $intro));
    $description = $region->tr('seo_description')
        ?: ($introPlain ? \Illuminate\Support\Str::limit($introPlain, 160) : null)
        ?: __('regions.default_description', ['region' => $name, 'count' => $routes->count()]);
    $hero = RoutePresenter::imageUrl($region->hero) ?? RoutePresenter::imageUrl($routes->first(fn ($r) => $r->thumbnail)?->thumbnail);
    $bestSeason = RoutePresenter::plain($region->tr('best_season'));
    $gettingThere = RoutePresenter::plain($region->tr('getting_there'));
    $totalKm = $routes->sum(fn ($r) => (float) $r->distance_km);
    $difficulties = $routes->pluck('difficulty')->filter()->countBy();
    $hasMap = $routes->isNotEmpty();
@endphp
<x-layouts.site
    :title="$title"
    :description="$description"
    :og-image="$hero"
    body-class="page ar-disc-page ar-region-page">
    @push('jsonld')
        {!! JsonLd::region($region, $routes, $faq, $hero) !!}
    @endpush
    <div class="ar-disc">
        <header @class(['ar-disc-hero', 'has-image' => $hero]) @if ($hero) style="--ar-hero: url('{{ $hero }}')" @endif>
            <a class="ar-disc-back" href="{{ lroute('regions.index') }}">← {{ __('regions.all_regions') }}</a>
            <span class="ar-disc-kicker">{{ __('regions.kicker') }}</span>
            <h1>{{ __('regions.hiking_in', ['region' => $name]) }}</h1>
            @if ($introPlain)
                <div class="ar-disc-lead">{!! nl2br(e($introPlain)) !!}</div>
            @elseif (filled($region->tr('description')))
                <p class="ar-disc-lead">{{ RoutePresenter::plain($region->tr('description')) }}</p>
            @endif
            <ul class="ar-disc-stats">
                <li><strong>{{ $routes->count() }}</strong><span>{{ __('regions.stat_routes') }}</span></li>
                @if ($totalKm > 0)
                    <li><strong>{{ RegionPage::km($totalKm) }}</strong><span>{{ __('regions.stat_km') }}</span></li>
                @endif
                @if ($refuges->isNotEmpty())
                    <li><strong>{{ $refuges->count() }}</strong><span>{{ __('regions.stat_refuges') }}</span></li>
                @endif
                @if ($areas->isNotEmpty())
                    <li><strong>{{ $areas->count() }}</strong><span>{{ __('regions.stat_areas') }}</span></li>
                @endif
            </ul>
            <div class="ar-disc-actions">
                <a class="ar-disc-btn" href="{{ lroute('routes.index', ['region' => $region->slug]) }}">{{ __('regions.filter_routes') }}</a>
                <a class="ar-disc-btn is-ghost" href="{{ lroute('trips.plan') }}">{{ __('discovery.planner') }}</a>
            </div>
        </header>

        @if ($bestSeason || $gettingThere)
            <div class="ar-disc-split">
                @if ($bestSeason)
                    <section class="ar-disc-panel">
                        <h2>{{ __('regions.best_season') }}</h2>
                        <p>{!! nl2br(e($bestSeason)) !!}</p>
                    </section>
                @endif
                @if ($gettingThere)
                    <section class="ar-disc-panel">
                        <h2>{{ __('regions.getting_there') }}</h2>
                        <p>{!! nl2br(e($gettingThere)) !!}</p>
                    </section>
                @endif
            </div>
        @endif

        @if ($children->isNotEmpty())
            <section class="ar-disc-section">
                <h2>{{ __('regions.subregions') }}</h2>
                <div class="ar-disc-chips">
                    @foreach ($children as $child)
                        <a class="ar-disc-chip" href="{{ lroute('regions.show', ['region' => $child->slug]) }}">{{ $child->tr('name') }} · {{ $child->routes_count }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($routes->isNotEmpty())
            <section class="ar-disc-section">
                <h2>{{ __('regions.routes_title', ['region' => $name]) }}</h2>
                @if ($difficulties->isNotEmpty())
                    <p class="ar-disc-muted">
                        @foreach (['easy', 'moderate', 'hard'] as $level)
                            @if ($difficulties->get($level))
                                <span>{{ __("common.difficulty.{$level}") }}: {{ $difficulties->get($level) }}</span>@if (! $loop->last) · @endif
                            @endif
                        @endforeach
                    </p>
                @endif
                <div class="alt-routes-grid ar-disc-routes">
                    @foreach ($routes as $route)
                        @include('routes.partials.card', ['route' => $route, 'eager' => false])
                    @endforeach
                </div>
            </section>
        @endif

        @if ($hasMap)
            <section class="ar-disc-section">
                <h2>{{ __('regions.map_title') }}</h2>
                <x-site.map :url="lroute('regions.map', ['region' => $region->slug])" :profile="false" height="520px" :label="__('regions.map_title')" />
                <ul class="ar-map-legend">
                    <li><i class="is-track"></i>{{ __('maps.track') }}</li>
                    <li><i style="background:#22c55e"></i>{{ __('maps.start') }}</li>
                    @if ($refuges->isNotEmpty())
                        <li><i style="background:#ff6b00"></i>{{ __('regions.refuge') }}</li>
                    @endif
                </ul>
            </section>
        @endif

        @if ($refuges->isNotEmpty())
            <section class="ar-disc-section">
                <h2>{{ __('regions.refuges_title') }}</h2>
                <div class="ar-disc-list">
                    @foreach ($refuges as $refuge)
                        <a class="ar-disc-row" href="{{ lroute('refuges.show', $refuge) }}">
                            <span class="ar-disc-row-icon" aria-hidden="true">⌂</span>
                            <span class="ar-disc-row-body">
                                <strong>{{ $refuge->tr('title') }}</strong>
                                <small>{{ collect([$refuge->tr('mountain'), $refuge->elevation_m ? number_format($refuge->elevation_m, 0, ',', '.').' m' : null])->filter()->implode(' · ') }}</small>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($areas->isNotEmpty())
            <section class="ar-disc-section">
                <h2>{{ __('regions.areas_title') }}</h2>
                <div class="ar-nature-areas">
                    @foreach ($areas as $area)
                        <a class="ar-nature-area ar-nature-area-{{ $area->kind }}" href="{{ $area->osmUrl() }}" target="_blank" rel="noopener">
                            <span class="ar-nature-area-icon" aria-hidden="true">{{ $area->kind === 'national_park' ? '✦' : '❦' }}</span>
                            <span class="ar-nature-area-copy">
                                <strong>{{ $area->displayName() }}</strong>
                                <small>{{ $area->designation ?: __("osm.kinds.{$area->kind}") }}</small>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($faq)
            <section class="ar-disc-section ar-disc-faq">
                <h2>{{ __('regions.faq_title') }}</h2>
                @foreach ($faq as $item)
                    <details @if ($loop->first) open @endif>
                        <summary>{{ $item['q'] }}</summary>
                        <p>{{ $item['a'] }}</p>
                    </details>
                @endforeach
            </section>
        @endif

        @include('discovery.partials.explore')
    </div>
</x-layouts.site>
