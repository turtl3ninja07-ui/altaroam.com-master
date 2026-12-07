{{-- Route card (core 012 altaroam_render_route_card) --}}
@use('App\Support\RoutePresenter')
@php
    $image = RoutePresenter::image($route->thumbnail, 'large');
    $meta = array_filter([
        '📏' => RoutePresenter::cardDistance($route->tr('distance_raw')),
        '⏱' => RoutePresenter::cardDuration($route->tr('duration_raw')),
        '▲' => RoutePresenter::cardElevation($route->tr('elevation_raw')),
    ]);
    $title = RoutePresenter::title($route->tr('title'));
    // rating_avg / rating_count / voted_difficulty: App\Support\Community\Ratings::withAggregates()
    $ratingCount = (int) ($route->rating_count ?? 0);
    $votedDifficulty = in_array($route->voted_difficulty ?? null, ['easy', 'moderate', 'hard'], true) ? $route->voted_difficulty : null;
@endphp
<div class="alt-route-card-wrap">
<a class="alt-route-card" href="{{ lroute('routes.show', $route) }}">
    <div class="alt-route-card-image">
        @if ($image)
            <img src="{{ $image['url'] }}" @if ($image['width']) width="{{ $image['width'] }}" height="{{ $image['height'] }}" @endif
                 class="attachment-large size-large wp-post-image" alt="{{ $route->thumbnail->alt ?? '' }}" decoding="async"
                 @if ($eager ?? false) fetchpriority="high" @else loading="lazy" @endif>
        @else
            <div class="alt-route-card-fallback alt-route-map-fallback" style="position:absolute;inset:0;overflow:hidden;background:#dfe7df;color:#0b1d2a;">
                <svg viewBox="0 0 640 360" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:0;width:100%;height:100%;"><rect width="640" height="360" fill="#dfe7df"/><g fill="none" stroke="#c6d0c8" stroke-width="2" opacity=".62" transform="rotate(-7 320 180)"><path d="M-40 55H680M-40 115H680M-40 175H680M-40 235H680M-40 295H680"/><path d="M35 -40V400M105 -40V400M175 -40V400M245 -40V400M315 -40V400M385 -40V400M455 -40V400M525 -40V400M595 -40V400"/></g><path d="M82 270 C135 258 151 205 205 203 S289 286 347 235 S405 118 472 133 S522 223 560 183 S586 95 600 63" fill="none" stroke="#ff6b00" stroke-width="12" stroke-linecap="round" stroke-dasharray="17 16"/><circle cx="66" cy="272" r="27" fill="#0b1d2a" stroke="white" stroke-width="7"/><text x="66" y="281" text-anchor="middle" font-family="Arial,sans-serif" font-size="25" font-weight="800" fill="white">Α</text><circle cx="603" cy="58" r="27" fill="#ff6b00" stroke="white" stroke-width="7"/><text x="603" y="67" text-anchor="middle" font-family="Arial,sans-serif" font-size="25" font-weight="800" fill="white">Τ</text></svg>
                <span style="position:absolute;top:18px;left:20px;padding:7px 11px;border-radius:9px;background:#0b1d2a;color:#fff;font-size:14px;font-weight:800;letter-spacing:.02em;box-shadow:0 5px 16px rgba(11,29,42,.18);"><span style="color:#ff6b00;">Alta</span>Roam</span>
                <span style="position:absolute;right:18px;bottom:17px;padding:9px 13px;border-radius:12px;background:rgba(255,255,255,.94);color:#65717a;font-size:11px;font-weight:750;box-shadow:0 5px 16px rgba(11,29,42,.12);">{{ __('routes.no_photo') }}</span>
            </div>
        @endif
        <span class="alt-route-save">♡</span>
        {{-- Active closure / hazard alert (App\Support\Safety\Hazards, loaded once per request) --}}
        @if ($cardAlert = app(\App\Support\Safety\Hazards::class)->forRoute($route)->first())
            <span class="ar-hazard-badge ar-hazard-badge--{{ $cardAlert->severity }}" title="{{ $cardAlert->tr('title') }}">
                {{ $cardAlert->icon() }} {{ $cardAlert->type === 'closure' ? __('safety.alerts.card_closed') : __("safety.types.{$cardAlert->type}") }}
            </span>
        @endif
    </div>
    <div class="alt-route-card-content">
        <h3>{{ $title }}</h3>
        <div class="alt-route-meta">
            @foreach ($meta as $icon => $label)
                <span>{{ $icon }} {{ $label }}</span>
            @endforeach
            @if ($ratingCount > 0)
                <span class="ar-card-rating" title="{{ trans_choice('community.ratings.count', $ratingCount, ['count' => $ratingCount]) }}">★ {{ number_format((float) $route->rating_avg, 1, app()->getLocale() === 'el' ? ',' : '.', '') }} ({{ $ratingCount }})</span>
            @endif
            @if ($votedDifficulty)
                <span class="ar-card-voted ar-voted-{{ $votedDifficulty }}" title="{{ __('community.ratings.voted_difficulty') }}">⛰ {{ __("common.difficulty.{$votedDifficulty}") }}</span>
            @endif
        </div>
    </div>
</a>
@include('community.save-button', ['route' => $route, 'variant' => 'card'])
</div>
