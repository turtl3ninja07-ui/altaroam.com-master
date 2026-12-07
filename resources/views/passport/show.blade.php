@php
    use App\Support\Community\Img;
    use App\Support\Community\Passport;

    $pp = $passport;
    $name = $user->display_name ?: $user->username;
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $regionCounts = $pp['regionCounts'];
    $membershipCount = $pp['memberships']->count();
    $signature = trim((string) $user->signature);
@endphp
<x-layouts.site :title="$name" :description="$user->bio ?: __('passport.routes_text')" :og-image="Img::media($user->avatar)"
                body-class="archive author author-{{ $user->slug }} author-{{ $user->id }} wp-custom-logo wp-embed-responsive wp-theme-altaroam">
<div class="ar-page">
<div class="ar-wrap">
<div class="ar-grid">

    <section class="ar-card ar-passport">
        <div class="ar-avatar">
            <img src="{{ Img::avatar($user, 300) }}" class="avatar avatar-300 photo" width="300" height="300" alt="" style="border-radius:50%;object-fit:cover;width:300px;height:300px;">
        </div>

        <div>
            <h1 class="ar-name">{{ $name }}</h1>
            <div class="ar-role">{{ $pp['level'] }}</div>
            @if ($pp['routeCount'] >= 1)
                <div class="ar-tag">{{ __('passport.verified') }}</div>
            @endif
            @if ($pp['memberYear'])
                <p class="ar-muted">{{ __('passport.member_since', ['year' => $pp['memberYear']]) }}</p>
            @endif

            @if ($pp['socials'])
                <div class="ar-socials" aria-label="{{ __('passport.social_links') }}">
                    @foreach ($pp['socials'] as $social)
                        <a class="ar-social" href="{!! $social['encoded'] ?? e($social['url']) !!}" target="_blank" rel="noopener noreferrer" title="{{ $social['label'] }}">{{ $social['icon'] }}</a>
                    @endforeach
                </div>
            @endif

            @if (filled($user->bio))
                <p class="ar-muted">{{ $user->bio }}</p>
            @endif

            <div class="ar-mini-stats">
                <div class="ar-mini-stat"><strong>{{ $pp['routeCount'] }}</strong><span>{{ __('passport.routes') }}</span></div>
                <div class="ar-mini-stat"><strong>{{ $pp['km'] }}</strong><span>km</span></div>
                <div class="ar-mini-stat"><strong>{{ $num($pp['elevation']) }}</strong><span>m+</span></div>
                <div class="ar-mini-stat"><strong>{{ $pp['photos'] }}</strong><span>{{ __('passport.photos') }}</span></div>
            </div>
        </div>

        <div class="ar-level-box">
            <div class="ar-muted">{{ __('passport.level_label') }}</div>
            <h3>{{ $pp['level'] }}</h3>
            <div class="ar-xp-box">
                <span>{{ __('passport.xp_label') }}</span>
                <strong>{{ $num($pp['xp']) }}</strong>
            </div>
        </div>
    </section>

    <div class="ar-dashboard-layout">
        <aside class="ar-card ar-explorer-summary">
            <div class="ar-summary-title">{{ __('passport.summary_title') }}</div>

            <div class="ar-summary-stats">
                <div class="ar-summary-stat"><span class="ar-summary-icon">🥾</span><div><strong>{{ $pp['routeCount'] }}</strong><small>{{ __('passport.routes') }}</small></div></div>
                <div class="ar-summary-stat"><span class="ar-summary-icon">↗</span><div><strong>{{ $num($pp['elevation']) }} m+</strong><small>{{ __('passport.total_ascent') }}</small></div></div>
                <div class="ar-summary-stat"><span class="ar-summary-icon">⌖</span><div><strong>{{ $pp['km'] }} km</strong><small>{{ __('passport.total_distance') }}</small></div></div>
                <div class="ar-summary-stat"><span class="ar-summary-icon">◉</span><div><strong>{{ $pp['explored'] }}</strong><small>{{ __('passport.regions') }}</small></div></div>
                <div class="ar-summary-stat"><span class="ar-summary-icon">▣</span><div><strong>{{ $pp['photos'] }}</strong><small>{{ __('passport.photos') }}</small></div></div>
            </div>

            <div class="ar-summary-level">
                <span>{{ __('passport.level_label') }}</span>
                <strong>{{ $pp['level'] }}</strong>
                <div class="ar-summary-xp-row"><b>{{ $num($pp['xp']) }} XP</b><em>{{ $pp['progress'] }}%</em></div>
                <div class="ar-summary-progress" style="--summary-progress:{{ $pp['progress'] }}%;"><i></i></div>
            </div>

            <div class="ar-summary-badges-title">{{ __('passport.badges_title') }}</div>
            <div class="ar-summary-badges">
                @foreach (['verified' => '🛡', 'trail' => '🧭', 'club' => '🏔', 'partner' => '🌱'] as $badge => $icon)
                    <div class="ar-summary-badge {{ $badge }}"><span>{{ $icon }}</span><b>{{ __("passport.badges.{$badge}.0") }}</b><small>{{ __("passport.badges.{$badge}.1") }}</small></div>
                @endforeach
            </div>
        </aside>

        <div class="ar-dashboard-main">
            <div class="ar-dashboard-panels">
                <section class="ar-card ar-map ar-dashboard-panel">
                    <div class="ar-map-top">
                        <div>
                            <h3>{{ __('passport.map_title') }}</h3>
                            <p class="ar-muted">{{ __('passport.map_text') }}</p>
                        </div>
                        <div class="ar-map-progress-text">{{ __('passport.map_count', ['count' => $pp['explored'], 'total' => count(Passport::REGIONS)]) }}</div>
                    </div>

                    <div class="ar-explorer-map-wrap">
                        <div class="ar-greece-svg ar-greece-svg-real" aria-label="{{ __('passport.map_aria') }}">
                            @include('passport.greece-map', ['regionCounts' => $regionCounts])
                        </div>

                        <div class="ar-map-legend">
                            <span class="active"><i></i>{{ __('passport.legend_explored') }}</span>
                            <span><i></i>{{ __('passport.legend_none') }}</span>
                        </div>

                        <ul class="ar-region-list">
                            @foreach (Passport::REGIONS as $region)
                                <li @class(['is-active' => $regionCounts[$region] > 0])>
                                    <span>{{ __("passport.region_names.{$region}") }}</span>
                                    <span class="ar-region-count">{{ $regionCounts[$region] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    @if ($pp['topMountains']->isNotEmpty())
                        <div class="ar-top-mountains">
                            @foreach ($pp['topMountains'] as $mountain => $total)
                                <span>🏔 {{ $mountain }} · {{ $total }}</span>
                            @endforeach
                        </div>
                    @endif

                    <div class="ar-map-progress" style="--ar-progress:{{ $pp['progress'] }}%;">
                        <div class="ar-muted">{{ __('passport.progress', ['percent' => $pp['progress']]) }}</div>
                        <div class="ar-map-progress-bar"><span></span></div>
                    </div>

                    <div class="ar-map-summary">
                        <div class="ar-map-summary-card">
                            <strong>{{ $pp['explored'] }}</strong>
                            <span>{{ __('passport.explored_regions') }}</span>
                        </div>
                        <div class="ar-map-summary-card">
                            <strong>{{ $pp['topRegion'] ? __("passport.region_names.{$pp['topRegion']}") : '—' }}</strong>
                            <span>{{ __('passport.top_region') }}</span>
                        </div>
                    </div>
                </section>

                <section class="ar-card ar-journey-card ar-dashboard-panel">
                    <h3>{{ __('passport.journey_title') }}</h3>
                    <p class="ar-muted">{{ __('passport.journey_text') }}</p>
                    <div class="ar-timeline">
                        <div class="ar-time">
                            <div class="ar-time-icon">🚀</div>
                            <div><strong>{{ $pp['memberYear'] }}</strong><br><span class="ar-muted">{{ __('passport.journey_joined') }}</span></div>
                        </div>

                        @if ($pp['firstRoute'])
                            <div class="ar-time">
                                <div class="ar-time-icon">🥾</div>
                                <div><strong>{{ __('passport.journey_first_route') }}</strong><br><span class="ar-muted">{{ $pp['firstRoute']->tr('title') }}</span></div>
                            </div>
                        @endif

                        @if ($pp['mountainCounts']->isNotEmpty())
                            <div class="ar-time">
                                <div class="ar-time-icon">🏔</div>
                                <div><strong>{{ __('passport.journey_first_mountain') }}</strong><br><span class="ar-muted">{{ $pp['mountainCounts']->keys()->first() }}</span></div>
                            </div>
                        @endif

                        @if ($pp['gpx'] > 0)
                            <div class="ar-time">
                                <div class="ar-time-icon">🧭</div>
                                <div><strong>{{ __('passport.journey_gpx') }}</strong><br><span class="ar-muted">{{ __('passport.journey_gpx_files', ['count' => $pp['gpx']]) }}</span></div>
                            </div>
                        @endif

                        <div class="ar-time">
                            <div class="ar-time-icon">⭐</div>
                            <div><strong>{{ $pp['level'] }}</strong><br><span class="ar-muted">{{ __('passport.journey_xp', ['xp' => $num($pp['xp'])]) }}</span></div>
                        </div>
                    </div>
                    <div class="ar-journey-footer">{{ __('passport.journey_footer') }} <span>→</span></div>
                </section>

                <section class="ar-card ar-achievements-card ar-dashboard-panel">
                    <h3>{{ __('passport.achievements_title') }}</h3>
                    <p class="ar-muted">{{ __('passport.achievements_text') }}</p>
                    <div class="ar-achievements">
                        @foreach ($pp['achievements'] as $a)
                            <div class="ar-ach {{ $a['unlocked'] ? 'is-unlocked' : 'is-locked' }}" style="--p:{{ $a['progress'] }}%;">
                                <div class="ar-ach-icon">{{ $a['unlocked'] ? $a['icon'] : '🔒' }}</div>
                                <span>{{ $a['key'] ? __("passport.achievements.{$a['key']}") : $a['title'] }}</span>
                                <small>{{ $a['unlocked'] ? __('passport.unlocked') : __('passport.locked') }}</small>
                                <div class="ar-ach-progress"><b></b></div>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            @if ($membershipCount)
                <section class="ar-card arx-community">
                    <div class="arx-community__head">
                        <div class="arx-community__title-wrap">
                            <h3 class="arx-community__title"><span class="arx-community__title-icon">👥</span> {{ __('passport.community_title') }}</h3>
                            <p class="ar-muted arx-community__subtitle">{{ __('passport.community_text') }}</p>
                        </div>
                        <div class="arx-community__count">{{ trans_choice('passport.community_count', $membershipCount, ['count' => $membershipCount]) }}</div>
                    </div>

                    <div @class(['arx-community__grid', 'is-single' => $membershipCount === 1, 'is-two' => $membershipCount === 2])>
                        @foreach ($pp['memberships'] as $m)
                            <a class="arx-community__card" href="{{ $m['url'] }}">
                                @if ($m['hero'])
                                    <span class="arx-community__card-bg" style="background-image:url('{{ $m['hero'] }}')" aria-hidden="true"></span>
                                @endif

                                <span class="arx-community__top">
                                    <span class="arx-community__logo">
                                        @if ($m['logo'])<img src="{{ $m['logo'] }}" alt="{{ $m['title'] }}" loading="lazy" decoding="async">@else{{ $m['icon'] }}@endif
                                    </span>
                                    <span class="arx-community__identity">
                                        <strong class="arx-community__name">{{ $m['title'] }}</strong>
                                        <span class="arx-community__tags">
                                            <span class="arx-community__tag">{{ $m['type'] }}</span>
                                            @if ($m['category'])<span class="arx-community__tag">{{ $m['category'] }}</span>@endif
                                            <span class="arx-community__tag arx-community__tag--role">{{ $m['role'] }}</span>
                                        </span>
                                    </span>
                                </span>

                                <p class="arx-community__description">{{ $m['subtitle'] ?: __('passport.community_fallback') }}</p>

                                <span class="arx-community__stats">
                                    <span class="arx-community__stat"><span class="arx-community__stat-icon">👥</span><strong>{{ $m['members'] }}</strong><small>{{ __('passport.community_members') }}</small></span>
                                    <span class="arx-community__stat"><span class="arx-community__stat-icon">🥾</span><strong>{{ $m['routes'] }}</strong><small>{{ __('passport.community_routes') }}</small></span>
                                    <span class="arx-community__stat"><span class="arx-community__stat-icon">📘</span><strong>{{ $m['guides'] }}</strong><small>{{ __('passport.community_guides') }}</small></span>
                                    <span class="arx-community__stat"><span class="arx-community__stat-icon">🌱</span><strong>{{ $m['actions'] }}</strong><small>{{ __('passport.community_actions') }}</small></span>
                                </span>

                                <span class="arx-community__action">{{ __('passport.view_profile') }} <span aria-hidden="true">→</span></span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>

    @include('passport.partials.hikes')

    <section class="ar-card ar-routes-section">
        <div class="ar-routes-head">
            <div>
                <h3>{{ __('passport.routes_title', ['name' => $name]) }}</h3>
                <p class="ar-muted">{{ __('passport.routes_text') }}</p>
                <div class="ar-routes-summary">
                    <span>🥾 {{ __('passport.routes_summary_routes', ['count' => $pp['routeCount']]) }}</span>
                    <span>📏 {{ $pp['km'] }} km</span>
                    <span>⛰ {{ $num($pp['elevation']) }} m+</span>
                    <span>🏔 {{ __('passport.routes_summary_mountains', ['count' => $pp['mountainCounts']->count()]) }}</span>
                </div>
            </div>
            <div class="ar-routes-count">{{ __('passport.routes_total', ['count' => $pp['routeCount']]) }}</div>
        </div>

        <div class="ar-routes-grid">
            @forelse ($pp['routes'] as $route)
                @php
                    $url = lroute('routes.show', $route);
                    $routeTitle = $route->tr('title');
                    $location = $route->tr('location');
                    $km = Passport::km($route);
                    $difficulty = $route->difficulty ? __("common.difficulty.{$route->difficulty}") : $route->tr('difficulty_raw');
                    $thumb = Img::media($route->thumbnail, 'large');
                @endphp
                <article class="ar-route-card">
                    <a class="ar-route-thumb" href="{{ $url }}" aria-label="{{ $routeTitle }}">
                        @if ($thumb)
                            <img src="{{ $thumb }}" class="attachment-large size-large wp-post-image" alt="" loading="lazy" decoding="async">
                        @else
                            <span></span>
                        @endif
                    </a>

                    <div class="ar-route-body">
                        <h4>{{ $routeTitle }}</h4>

                        @if ($location)
                            <div class="ar-route-location">📍 {{ $location }}</div>
                        @endif

                        <div class="ar-route-meta">
                            @if ($km > 0)<span>📏 {{ rtrim(rtrim(number_format($km, 2, '.', ''), '0'), '.') }} km</span>@endif
                            @if ($route->tr('duration_raw'))<span>⏱ {{ $route->tr('duration_raw') }}</span>@endif
                            @if ($difficulty)<span class="{{ Passport::difficultyClass($route->difficulty ?? $difficulty) }}">⛰ {{ $difficulty }}</span>@endif
                        </div>

                        <p class="ar-route-excerpt">{{ Passport::excerpt($route) }}</p>

                        <a class="ar-btn" href="{{ $url }}">{{ __('passport.view_route') }}</a>
                    </div>
                </article>
            @empty
                <div class="ar-route-empty">{{ __('passport.routes_empty') }}</div>
            @endforelse
        </div>
    </section>

    @if ($signature !== '')
        <section class="ar-card ar-signature">
            <blockquote>“{{ $signature }}”</blockquote>
            <span>{{ __('passport.signature', ['name' => $name]) }}</span>
        </section>
    @endif

</div>
</div>
</div>
</x-layouts.site>
