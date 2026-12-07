{{-- Route card of the /diadromes archive (direction K): photo + difficulty, title, region and stats, 12-month best-season strip --}}
@use('App\Support\RoutePresenter')
@use('App\Support\SeasonMonths')
@php
    $image = RoutePresenter::image($route->thumbnail, 'large');
    $title = RoutePresenter::title($route->tr('title'));
    $region = $route->regions->first()?->tr('name');
    $meta = array_filter([
        RoutePresenter::cardDistance($route->tr('distance_raw')),
        RoutePresenter::cardDuration($route->tr('duration_raw')),
        ($elevation = RoutePresenter::cardElevation($route->tr('elevation_raw'))) !== '' ? '▲ '.$elevation : '',
    ]);
    $difficulty = in_array($route->difficulty, ['easy', 'moderate', 'hard'], true) ? $route->difficulty : null;
    // The season is parsed from the Greek text; the label shows the current locale's text
    $months = SeasonMonths::months($route->season);
    $seasonText = trim((string) $route->tr('season'));
    $monthNames = __('routes.months');
    $monthShort = __('routes.months_short');
    $stripLabel = count($months) === 12
        ? __('routes.season_all_year')
        : implode(', ', array_map(fn ($m) => $monthShort[$m], $months));
    $now = (int) now()->format('n') - 1;
    // rating_avg / rating_count: App\Support\Community\Ratings::withAggregates()
    $ratingCount = (int) ($route->rating_count ?? 0);
    $votedDifficulty = in_array($route->voted_difficulty ?? null, ['easy', 'moderate', 'hard'], true) ? $route->voted_difficulty : null;
    $hazard = app(\App\Support\Safety\Hazards::class)->forRoute($route)->first();
@endphp
<div class="alt-route-card-wrap">
<a class="alt-rk-card" href="{{ lroute('routes.show', $route) }}">
    <div class="alt-rk-media">
        @if ($image)
            <img src="{{ $image['url'] }}" @if ($image['width']) width="{{ $image['width'] }}" height="{{ $image['height'] }}" @endif
                 alt="{{ $route->thumbnail->alt ?? '' }}" decoding="async"
                 @if ($eager ?? false) fetchpriority="high" @else loading="lazy" @endif>
        @else
            <svg class="alt-rk-ridge" viewBox="0 0 300 170" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
                <path d="M0 170 L0 120 L48 82 L82 104 L132 46 L176 96 L214 70 L262 112 L300 92 L300 170 Z" fill="#163248"/>
                <path d="M0 170 L0 140 L60 116 L110 132 L170 104 L230 128 L300 112 L300 170 Z" fill="#0f2738"/>
                <path d="M30 150 C80 140 110 118 150 122 S230 92 280 70" fill="none" stroke="#ff6b00" stroke-width="3" stroke-linecap="round" stroke-dasharray="6 7"/>
            </svg>
            <span class="alt-rk-nophoto">{{ __('routes.no_photo') }}</span>
        @endif
        @if ($difficulty)
            <span class="alt-rk-badge alt-rk-diff-{{ $difficulty }}">{{ __("common.difficulty.{$difficulty}") }}</span>
        @endif
        {{-- Active closure / hazard alert (App\Support\Safety\Hazards, loaded once per request) --}}
        @if ($hazard)
            <span class="ar-hazard-badge ar-hazard-badge--{{ $hazard->severity }} alt-rk-hazard" title="{{ $hazard->tr('title') }}">
                {{ $hazard->icon() }} {{ $hazard->type === 'closure' ? __('safety.alerts.card_closed') : __("safety.types.{$hazard->type}") }}
            </span>
        @endif
    </div>
    <div class="alt-rk-body">
        <h3 class="alt-rk-title">{{ $title }}</h3>
        @if ($region || $meta)
            <span class="alt-rk-meta">{{ implode(' · ', array_filter([$region, ...$meta])) }}</span>
        @endif
        @if ($ratingCount > 0 || $votedDifficulty)
            <span class="alt-rk-rating">
                @if ($ratingCount > 0)
                    <span title="{{ trans_choice('community.ratings.count', $ratingCount, ['count' => $ratingCount]) }}">★ {{ number_format((float) $route->rating_avg, 1, app()->getLocale() === 'el' ? ',' : '.', '') }} ({{ $ratingCount }})</span>
                @endif
                @if ($votedDifficulty)
                    <span class="ar-voted-{{ $votedDifficulty }}" title="{{ __('community.ratings.voted_difficulty') }}">⛰ {{ __("common.difficulty.{$votedDifficulty}") }}</span>
                @endif
            </span>
        @endif
        <div class="alt-rk-season">
            <div class="alt-rk-strip" role="img" aria-label="{{ $months ? __('routes.season_strip', ['months' => $stripLabel]) : __('routes.season_unknown') }}">
                @foreach ($monthNames as $i => $name)
                    <span @class(['on' => in_array($i, $months, true), 'now' => $i === $now]) title="{{ $name }}"></span>
                @endforeach
            </div>
            <span class="alt-rk-season-text">{{ $seasonText !== '' ? __('routes.season_label', ['season' => $seasonText]) : __('routes.season_unknown') }}</span>
        </div>
    </div>
</a>
@include('community.save-button', ['route' => $route, 'variant' => 'card'])
</div>
