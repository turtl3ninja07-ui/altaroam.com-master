@use('App\Support\RoutePresenter')
@php
    $locale = app()->getLocale();
    $date = fn ($value, string $format = 'D MMMM YYYY') => $value ? $value->copy()->locale($locale)->isoFormat($format) : null;

    $title = RoutePresenter::title($trail->tr('title'));
    $url = lroute('routes.show', $trail);
    $hero = RoutePresenter::image($trail->thumbnail);
    $overview = RoutePresenter::plain($trail->tr('overview'));
    $location = RoutePresenter::plain($trail->tr('location'));
    $season = RoutePresenter::plain($trail->tr('season'));
    $routeType = RoutePresenter::plain($trail->tr('route_type'));
    $difficulty = $trail->difficulty ? __("common.difficulty.{$trail->difficulty}") : $trail->tr('difficulty_raw');

    $distanceStat = RoutePresenter::stat($trail->tr('distance_raw'), 'km');
    $durationStat = $isMultiday && $totalDays ? __('routes.days', ['count' => $totalDays]) : RoutePresenter::stat($trail->tr('duration_raw'), 'h');
    $elevationStat = RoutePresenter::stat($trail->tr('elevation_raw'), 'm');

    $texts = [
        'description' => RoutePresenter::plain($trail->tr('description')),
        'tips' => RoutePresenter::plain($trail->tr('tips')),
        'attention' => RoutePresenter::plain($trail->tr('attention')),
        'highlights' => RoutePresenter::plain($trail->tr('highlights')),
        'extra' => RoutePresenter::plain($trail->tr('extra_info')),
    ];

    $status = array_key_exists($trail->trail_status, __('routes.status')) ? $trail->trail_status : 'unknown';
    $condition = array_key_exists($trail->trail_condition, __('routes.condition')) ? $trail->trail_condition : 'unknown';
    $marking = array_key_exists($trail->trail_marking, __('routes.marking')) ? $trail->trail_marking : 'unknown';
    $quality = array_values(array_intersect(array_keys(__('routes.quality')), (array) $trail->data_quality));
    $certLabel = $trail->certification_type ? (__('routes.certification')[$trail->certification_type] ?? null) : null;
    $managerName = $manager?->tr('title');

    // Nav: only links for sections that are rendered (live hid empty ones with :has() CSS)
    $nav = array_filter([
        'authority' => true,
        'stages' => $isMultiday && $stages->isNotEmpty(),
        // AltaRoam-Laravel layout: highlights sit inside Description, tips + attention share one section
        'description' => filled($texts['description']) || filled($texts['highlights']),
        'tips' => filled($texts['tips']) || filled($texts['attention']),
        'extra' => filled($texts['extra']),
        'gallery' => $gallery->isNotEmpty(),
        'social' => ! empty($socialEmbeds),
        'hikes' => $trail->status === 'published',
        'map' => $wikilocId || $trail->gpx || ($trail->start_lat !== null && $trail->start_lng !== null),
    ]);
    $wikilocSrc = $wikilocId ? "https://www.wikiloc.com/wikiloc/embedv2.do?id={$wikilocId}&elevation=on&images=on&maptype=H" : null;
    // Own MapLibre map (GPX track / start point); Wikiloc embed only as a fallback
    $ownMap = $trail->gpx || ($trail->start_lat !== null && $trail->start_lng !== null);
    $mapUrl = route('routes.map', $trail);
@endphp
<x-layouts.site
    :title="$title"
    :description="$overview ?: $texts['description']"
    :og-image="$hero['url'] ?? null"
    :canonical="$url"
    :noindex="$isPreview"
    :ecosystem-css="$source !== 'community' && ! empty($connected)"
    body-class="wp-singular routes-template-default single single-routes postid-{{ $trail->id }}">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-v3-route"
                 x-data="singleRoute({ images: @js($gallery->all()) })"
                 @keydown.window="keydown($event)">

            {{-- HERO --}}
            <section class="ar-v3-hero">
                <div class="ar-v3-hero-content">
                    <div class="ar-v3-breadcrumbs">{{ __('routes.breadcrumb_home') }} › {{ __('routes.breadcrumb_routes') }} › {{ $title }}</div>

                    <h1>{{ $title }}</h1>

                    <div class="ar-v3-authority-badges ar-v3-authority-badges-premium">
                        <span class="ar-v3-authority-badge ar-source-{{ $source }}"><span class="ar-badge-icon">✓</span>{{ __("routes.source.{$source}") }}</span>
                        @if ($isMultiday)
                            <span class="ar-v3-authority-badge ar-multiday-badge"><span class="ar-badge-icon">⌁</span>{{ __('routes.multiday_badge') }}@if ($totalDays) · {{ __('routes.days', ['count' => $totalDays]) }}@endif</span>
                        @endif
                        @if ($source !== 'community')
                            <span class="ar-v3-authority-badge ar-live-status ar-live-status-{{ $status }}"><span class="ar-badge-icon">●</span>{{ __("routes.status.{$status}") }}</span>
                        @endif
                        @if ($managerName)
                            <span class="ar-v3-authority-badge ar-managed-badge"><span class="ar-badge-icon">◇</span>{{ __('routes.managed_by', ['name' => $managerName]) }}</span>
                        @endif
                        @if ($certLabel)
                            <span class="ar-v3-authority-badge ar-cert-badge"><span class="ar-badge-icon">★</span>{{ $certLabel }}</span>
                        @endif
                        @if ($trail->last_verified_at)
                            <span class="ar-v3-authority-badge ar-verified-badge"><span class="ar-badge-icon">▣</span>{{ __('routes.verified', ['date' => $date($trail->last_verified_at, 'MMM YYYY')]) }}</span>
                        @endif
                    </div>

                    @if ($location)
                        <div class="ar-v3-location">📍 {{ $location }}</div>
                    @endif

                    @if ($overview)
                        <p class="ar-v3-intro">{!! nl2br(e($overview)) !!}</p>
                    @endif

                    <div class="ar-v3-buttons">
                        @if ($gpxUrl)
                            <a href="{{ $gpxUrl }}" class="ar-v3-btn-main">{{ __('routes.download_gpx') }}</a>
                        @endif
                        @if ($ownMap || $wikilocSrc)
                            <a href="#map" class="ar-v3-btn-map">{{ __('routes.view_map') }}</a>
                        @endif
                        @include('routes.partials.offline-embed')
                    </div>

                    @if ($isPreview)
                        <p class="ar-v3-preview-notice">{{ __('routes.preview_notice') }}</p>
                    @endif
                </div>

                <div class="ar-v3-hero-map">
                    @if ($hero)
                        <div class="ar-v3-hero-image">
                            <img src="{{ $hero['url'] }}" @if ($hero['width']) width="{{ $hero['width'] }}" height="{{ $hero['height'] }}" @endif
                                 class="attachment-full size-full wp-post-image" alt="{{ $trail->thumbnail->alt ?? '' }}" fetchpriority="high" decoding="async">
                            <div class="ar-v3-image-overlay"></div>
                            <div class="ar-v3-image-bottom">
                                <div class="ar-v3-gallery-count">📸 {{ __('routes.photos_count', ['count' => $gallery->count()]) }}</div>
                            </div>
                        </div>
                    @elseif ($ownMap)
                        <x-site.map :url="$mapUrl" height="520px" :profile="false" class="ar-v3-hero-ar-map" />
                    @elseif ($wikilocSrc)
                        <iframe frameborder="0" scrolling="no" width="100%" height="520" src="{{ $wikilocSrc }}" title="{{ __('routes.section_map') }}"></iframe>
                    @else
                        <div class="ar-v3-hero-image ar-v3-hero-fallback" style="position:relative;width:100%;height:100%;min-height:420px;overflow:hidden;background:#dfe7df;border-radius:28px;">
                            <svg viewBox="0 0 640 420" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:0;width:100%;height:100%;"><rect width="640" height="420" fill="#dfe7df"/><g fill="none" stroke="#c6d0c8" stroke-width="2" opacity=".62" transform="rotate(-7 320 210)"><path d="M-40 55H680M-40 125H680M-40 195H680M-40 265H680M-40 335H680M-40 405H680"/><path d="M35 -50V470M105 -50V470M175 -50V470M245 -50V470M315 -50V470M385 -50V470M455 -50V470M525 -50V470M595 -50V470"/></g><path d="M75 330 C130 315 150 250 205 248 S290 335 350 275 S410 135 480 155 S530 260 570 205 S595 105 610 70" fill="none" stroke="#ff6b00" stroke-width="13" stroke-linecap="round" stroke-dasharray="18 17"/><circle cx="60" cy="332" r="29" fill="#0b1d2a" stroke="white" stroke-width="7"/><text x="60" y="342" text-anchor="middle" font-family="Arial,sans-serif" font-size="27" font-weight="800" fill="white">Α</text><circle cx="612" cy="66" r="29" fill="#ff6b00" stroke="white" stroke-width="7"/><text x="612" y="76" text-anchor="middle" font-family="Arial,sans-serif" font-size="27" font-weight="800" fill="white">Τ</text></svg>
                            <span style="position:absolute;top:24px;left:25px;padding:9px 14px;border-radius:10px;background:#0b1d2a;color:#fff;font-size:17px;font-weight:800;box-shadow:0 6px 18px rgba(11,29,42,.18);"><span style="color:#ff6b00;">Alta</span>Roam</span>
                            <span style="position:absolute;right:24px;bottom:23px;padding:11px 16px;border-radius:14px;background:rgba(255,255,255,.95);color:#65717a;font-size:13px;font-weight:750;box-shadow:0 6px 18px rgba(11,29,42,.13);">{{ __('routes.no_photo_hero') }}</span>
                        </div>
                    @endif
                </div>
            </section>

            {{-- Active trail closures / hazard alerts (resources/views/safety/alerts/banner) --}}
            @include('safety.alerts.banner', ['hazardAlerts' => app(\App\Support\Safety\Hazards::class)->forRoute($trail)])

            @if ($gallery->isNotEmpty())
                <section id="gallery" class="ar-v3-hero-gallery-strip">
                    @foreach ($gallery->take(5) as $i => $img)
                        <a href="{{ $img }}" @class(['alt-lightbox-img', 'ar-v3-hero-thumb', 'active' => $i === 0]) aria-label="{{ __('routes.lightbox_alt') }} {{ $i + 1 }}" @click.prevent="open({{ $i }})">
                            <img src="{{ $img }}" loading="lazy" alt="">
                        </a>
                    @endforeach
                    @if ($gallery->count() > 5)
                        <a href="{{ $gallery[5] }}" class="alt-lightbox-img ar-v3-hero-thumb ar-v3-hero-thumb-more" @click.prevent="open(5)">
                            <img src="{{ $gallery[5] }}" loading="lazy" alt="">
                            <span>+{{ $gallery->count() - 5 }}<br>{{ __('routes.photos_more') }}</span>
                        </a>
                    @endif
                </section>
            @endif

            {{-- STATS: AltaRoam-Laravel order (distance, difficulty, duration, ascent, type); season lives in the sidebar info card --}}
            @php
                $stats = array_filter([
                    [__('routes.stat_distance'), $distanceStat, ''],
                    [__('routes.stat_difficulty'), $difficulty, ''],
                    [__('routes.stat_duration'), $durationStat, $isMultiday && $totalDays ? 'ar-v3-stat-multiday' : ''],
                    [__('routes.stat_elevation'), $elevationStat, ''],
                    [__('routes.stat_type'), $routeType, ''],
                ], fn ($stat) => filled($stat[1]));
            @endphp
            @if ($stats)
                <section class="ar-v3-stats">
                    @foreach ($stats as [$label, $value, $class])
                        <div @class(['ar-v3-stat-card', $class])>
                            <span>{{ $label }}</span>
                            <strong>{{ $value }}</strong>
                        </div>
                    @endforeach
                </section>
            @endif

            {{-- NAVIGATION --}}
            <nav class="ar-v3-nav">
                @foreach (array_keys($nav) as $anchor)
                    <a href="#{{ $anchor }}" :class="{ active: current === @js($anchor) }">{{ __("routes.nav.{$anchor}") }}</a>
                @endforeach
            </nav>

            <div class="ar-v3-layout ar-v3-layout--3col">
                {{-- Left column: live weather (routes/partials/conditions); moved out of the right sidebar --}}
                <aside class="ar-v3-weather-col">
                    @includeIf('routes.partials.conditions')

                    {{-- Share the route (moved from the right sidebar to sit under the weather) --}}
                    <div class="ar-v3-side-card ar-v3-share-card" :class="{ copied: copied }">
                        <h3>{{ __('routes.share_title') }}</h3>
                        <div class="ar-v3-share-icons">
                            <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($url) }}" target="_blank" rel="noopener" class="ar-v3-share-icon" aria-label="Facebook">f</a>
                            <a href="https://x.com/intent/tweet?url={{ urlencode($url) }}&amp;text={{ urlencode($title) }}" target="_blank" rel="noopener" class="ar-v3-share-icon" aria-label="X">𝕏</a>
                            <a href="mailto:?subject={{ rawurlencode($title) }}&amp;body={{ rawurlencode($url) }}" class="ar-v3-share-icon" aria-label="Email">✉</a>
                            <button type="button" class="ar-v3-share-icon ar-v3-copy-link" data-url="{{ $url }}" @click="copy(@js($url))" aria-label="{{ __('routes.copy_link') }}">🔗</button>
                        </div>
                        <p class="ar-v3-copy-message">{{ __('routes.copied') }}</p>
                    </div>
                </aside>

                <div class="ar-v3-main">
                    @include('routes.partials.authority')

                    @if ($isMultiday && $stages->isNotEmpty())
                        @include('routes.partials.stages')
                    @endif

                    {{-- Description + "what you'll see" box, then one "Tips & Caution" section (AltaRoam-Laravel layout) --}}
                    @if (filled($texts['description']) || filled($texts['highlights']))
                        <section id="description" class="ar-v3-section">
                            <h2>{{ __('routes.section_description') }}</h2>
                            @if (filled($texts['description']))
                                <p>{!! nl2br(e($texts['description'])) !!}</p>
                            @endif
                            @if (filled($texts['highlights']))
                                <div class="ar-note ar-note-tip">
                                    <span class="ar-note-ic" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></svg></span>
                                    <span class="ar-note-body"><span class="ar-note-lbl">{{ __('routes.note_highlights') }}</span><span class="ar-note-txt">{{ $texts['highlights'] }}</span></span>
                                </div>
                            @endif
                        </section>
                    @endif

                    @if (filled($texts['tips']) || filled($texts['attention']))
                        <section id="tips" class="ar-v3-section">
                            <h2>{{ __('routes.section_tips_attention') }}</h2>
                            @if (filled($texts['tips']))
                                <div class="ar-note ar-note-advice">
                                    <span class="ar-note-ic" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0-3.5 10.9V17h7v-3.1A6 6 0 0 0 12 3zM9.5 21h5"/></svg></span>
                                    <span class="ar-note-body"><span class="ar-note-lbl">{{ __('routes.note_tips') }}</span><span class="ar-note-txt">{{ $texts['tips'] }}</span></span>
                                </div>
                            @endif
                            @if (filled($texts['attention']))
                                <div class="ar-note ar-note-warning">
                                    <span class="ar-note-ic" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l10 18H2zM12 10v5M12 18h.01"/></svg></span>
                                    <span class="ar-note-body"><span class="ar-note-lbl">{{ __('routes.note_attention') }}</span><span class="ar-note-txt">{{ $texts['attention'] }}</span></span>
                                </div>
                            @endif
                        </section>
                    @endif

                    @if ($socialEmbeds)
                        <section id="social" class="ar-v3-section ar-v3-social-section">
                            <h2>{{ __('routes.section_social') }}</h2>
                            <div class="ar-v3-social-grid">
                                @foreach ($socialEmbeds as $embed)
                                    @if ($embed['type'] === 'instagram')
                                        <blockquote class="instagram-media" data-instgrm-permalink="{{ $embed['url'] }}" data-instgrm-version="14"><a href="{{ $embed['url'] }}" target="_blank" rel="noopener">Instagram</a></blockquote>
                                    @elseif ($embed['type'] === 'youtube')
                                        <iframe src="https://www.youtube.com/embed/{{ $embed['id'] }}" allowfullscreen loading="lazy" title="YouTube"></iframe>
                                    @else
                                        <div class="fb-post" data-href="{{ $embed['url'] }}" data-width="100%"></div>
                                    @endif
                                @endforeach
                            </div>
                            @if (collect($socialEmbeds)->contains('type', 'facebook'))
                                <div id="fb-root"></div>
                                <script async defer crossorigin="anonymous" src="https://connect.facebook.net/{{ $locale === 'el' ? 'el_GR' : 'en_US' }}/sdk.js#xfbml=1&version=v19.0"></script>
                            @endif
                            @if (collect($socialEmbeds)->contains('type', 'instagram'))
                                <script async src="https://www.instagram.com/embed.js"></script>
                            @endif
                        </section>
                    @endif

                    @if (filled($texts['extra']))
                        <section id="extra" class="ar-v3-section ar-v3-attention">
                            <h2>{{ __('routes.section_extra') }}</h2>
                            <p>{!! nl2br(e($texts['extra'])) !!}</p>
                        </section>
                    @endif

                    {{-- Nature around the route: OSM peaks, water points, protected areas (routes/partials/nature) --}}
                    @includeIf('routes.partials.nature')
                    {{-- Community trail reports + "report a problem" form (routes/partials/report) --}}
                    @includeIf('routes.partials.report')
                    {{-- Community hike logs, ratings, saves, region follows (routes/partials/hikes) --}}
                    @include('routes.partials.hikes')
                    {{-- Routes, refuges, villages and POIs close by + "add to trip" (routes/partials/nearby) --}}
                    @includeIf('routes.partials.nearby')
                    {{-- Upcoming events on this route + local partners (components/events, components/partners) --}}
                    <x-events.upcoming :route="$trail" />
                    <x-partners.local :for="$trail" variant="section" />

                    @if ($ownMap)
                        <section id="map" class="ar-v3-section ar-v3-map-section">
                            <h2>{{ __('routes.section_map') }}</h2>
                            <x-site.map :url="$mapUrl" :photos="$trail->status === 'published' ? route('routes.photos', ['trail' => $trail, 'locale' => $locale]) : null" />
                            <ul class="ar-map-legend">
                                <li><i class="is-track"></i>{{ __('maps.track') }}</li>
                                <li><i style="background:#22c55e"></i>{{ __('maps.start') }}</li>
                                <li><i style="background:#ef4444"></i>{{ __('maps.end') }}</li>
                                @if ($trail->waterPoints()->where('status', 'published')->exists())
                                    <li><i style="background:#0ea5e9"></i>{{ __('maps.water') }}</li>
                                @endif
                                @if ($wikilocSrc)
                                    <li><a href="https://www.wikiloc.com/wikiloc/view.do?id={{ $wikilocId }}" target="_blank" rel="noopener">Wikiloc ↗</a></li>
                                @endif
                            </ul>
                        </section>
                    @elseif ($wikilocSrc)
                        <section id="map" class="ar-v3-section ar-v3-map-section">
                            <h2>{{ __('routes.section_map') }}</h2>
                            <div class="ar-v3-full-map">
                                <iframe frameborder="0" scrolling="no" width="100%" height="520" loading="lazy" src="{{ $wikilocSrc }}" title="{{ __('routes.section_map') }}"></iframe>
                            </div>
                        </section>
                    @endif
                </div>

                @include('routes.partials.sidebar')
            </div>

            @if ($gallery->isNotEmpty())
                <div class="ar-v3-lightbox" :class="{ active: lightbox }" @click.self="close()" x-cloak role="dialog" aria-modal="true" aria-label="{{ __('routes.lightbox_alt') }}" x-trap="lightbox">
                    <button class="ar-v3-lightbox-close" type="button" @click="close()" aria-label="{{ __('routes.lightbox_close') }}">×</button>
                    <button class="ar-v3-lightbox-prev" type="button" @click.stop="show(index - 1)" aria-label="{{ __('routes.lightbox_prev') }}">‹</button>
                    <img :src="images[index]" src="{{ $gallery->first() }}" alt="{{ __('routes.lightbox_alt') }}" loading="lazy" decoding="async">
                    <button class="ar-v3-lightbox-next" type="button" @click.stop="show(index + 1)" aria-label="{{ __('routes.lightbox_next') }}">›</button>
                </div>
            @endif
        </section>
    </div>
</x-layouts.site>
