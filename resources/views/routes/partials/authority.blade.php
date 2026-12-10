{{-- #authority: compact "data reliability" summary (AltaRoam-Laravel style), always visible, with the full
     Community card / Trail Passport (official, certified) behind a toggle (core 083) --}}
@use('App\Support\RoutePresenter')
@php
    $trustLastCheck = $trail->last_inspection_at ?? $trail->last_verified_at;
    $trustReports = \App\Models\TrailReport::where('route_id', $trail->id)->where('moderation_status', 'published')->count();
    $trustWarning = $source !== 'community' ? $trail->tr('trail_warning') : null;
@endphp
<section id="authority" class="ar-v3-section ar-v3-authority-section ar-authority-compact ar-authority-theme-{{ $source }}" x-data="{ open: false }">
    <h2>{{ __('routes.trust_title') }}</h2>
    <div class="ar-trust">
        <div><i @class(['is-ok' => $source !== 'community', 'is-warn' => $source === 'community'])></i><span><b>{{ __("routes.trust_source.{$source}") }}</b><small>{{ $source === 'certified' && $certLabel ? $certLabel : __("routes.trust_source_text.{$source}") }}</small></span></div>
        @if ($source !== 'community')
            <div><i @class(['is-ok' => $status === 'open', 'is-warn' => $status !== 'open'])></i><span><b>{{ __('routes.trust_status') }}</b><small>{{ __("routes.status.{$status}") }}</small></span></div>
        @endif
        <div><i @class(['is-ok' => $trustLastCheck, 'is-warn' => ! $trustLastCheck])></i><span><b>{{ __('routes.trust_last_check') }}</b><small>{{ $date($trustLastCheck) ?? __('routes.trust_not_recorded') }}</small></span></div>
        <div><i @class(['is-ok' => $managerName, 'is-warn' => ! $managerName])></i><span><b>{{ __('routes.trust_maintainer') }}</b><small>
            @if ($managerName && $manager)
                <a href="{{ lroute('ecosystem.show', $manager) }}">{{ $managerName }}</a>
            @else
                {{ __('routes.not_declared') }}
            @endif
        </small></span></div>
        <div><i @class(['is-ok' => $trustReports > 0, 'is-warn' => $trustReports === 0])></i><span><b>{{ __('routes.trust_reports') }}</b><small>
            @if ($trustReports > 0)
                <a href="#reports">{{ trans_choice('routes.trust_reports_count', $trustReports, ['count' => $trustReports]) }}</a>
            @else
                {{ __('routes.trust_reports_none') }}
            @endif
        </small></span></div>
    </div>

    @if (filled($trustWarning))
        <div class="ar-passport-warning"><span>!</span><div><strong>{{ __('routes.warning_title') }}</strong><p>{!! nl2br(e($trustWarning)) !!}</p></div></div>
    @endif

    <p class="ar-trust-note">{{ __('routes.community_note') }}</p>

    <button type="button" class="ar-trust-toggle" @click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="authority-details">
        <span x-show="! open">{{ $source === 'community' ? __('routes.trust_more_community') : __('routes.trust_more_passport') }}</span>
        <span x-show="open" x-cloak>{{ __('routes.trust_less') }}</span>
        <b :class="{ 'is-open': open }" aria-hidden="true">▾</b>
    </button>

    <div id="authority-details" class="ar-authority-details ar-v3-authority-experience" x-show="open" x-collapse x-cloak>
    @if ($source === 'community')
        <div class="ar-community-authority-card">
            <div class="ar-community-icon">◎</div>
            <div class="ar-community-copy">
                <span class="ar-v3-authority-kicker">{{ __('routes.community_kicker') }}</span>
                <h2>{{ __('routes.community_title') }}</h2>
                <p>{{ __('routes.community_text') }}</p>
                <div class="ar-community-meta-grid">
                    <div><span>{{ __('routes.community_creator') }}</span><strong>{{ $trail->author?->display_name ?? 'AltaRoam' }}</strong></div>
                    <div><span>{{ __('routes.community_published') }}</span><strong>{{ $date($trail->published_at ?? $trail->created_at) }}</strong></div>
                    <div><span>{{ __('routes.community_updated') }}</span><strong>{{ $date($trail->updated_at) }}</strong></div>
                    <div><span>{{ __('routes.community_status') }}</span><strong>{{ __('routes.community_submission') }}</strong></div>
                </div>
                <div class="ar-community-note"><span>ⓘ</span><p>{{ __('routes.community_note') }}</p></div>
            </div>
        </div>
    @else
        @php
            $notDeclared = __('routes.not_declared');
            $hasQuality = $quality || filled($trail->official_source_url);
            $hasPartners = $partners->isNotEmpty();
            $timeline = $trail->timeline->reverse()->values();
            $certs = $trail->certifications;
        @endphp
        <div class="ar-trail-passport">
            <header class="ar-passport-head ar-passport-head-simple">
                <div>
                    <span class="ar-v3-authority-kicker">{{ __('routes.passport_kicker') }}</span>
                    <h2>{{ __('routes.passport_title') }}</h2>
                    <p>{{ __('routes.passport_text') }}</p>
                </div>
            </header>

            {{-- Status, last check, management and the warning are in the always-visible summary above --}}
            <div class="ar-passport-status-grid ar-passport-status-grid-simple">
                <article class="ar-passport-metric">
                    <span class="ar-passport-metric-icon">↗</span>
                    <div><small>{{ __('routes.metric_condition') }}</small><strong>{{ __("routes.condition.{$condition}") }}</strong></div>
                </article>
                <article class="ar-passport-metric">
                    <span class="ar-passport-metric-icon">◇</span>
                    <div><small>{{ __('routes.metric_marking') }}</small><strong>{{ __("routes.marking.{$marking}") }}</strong></div>
                </article>
            </div>

            <div class="ar-passport-date-strip">
                <div><span>{{ __('routes.passport_last_inspection') }}</span><strong>{{ $date($trail->last_inspection_at) ?? $notDeclared }}</strong></div>
                <div><span>{{ __('routes.passport_last_maintenance') }}</span><strong>{{ $date($trail->last_maintenance_at) ?? $notDeclared }}</strong></div>
                <div><span>{{ __('routes.passport_next_inspection') }}</span><strong>{{ $date($trail->next_inspection_at) ?? __('routes.not_scheduled') }}</strong></div>
            </div>

            @if ($hasQuality || $hasPartners)
                <div @class(['ar-passport-columns', 'is-single' => $hasQuality xor $hasPartners])>
                    @if ($hasQuality)
                        <section class="ar-passport-panel">
                            <div class="ar-passport-panel-head"><div><span>{{ __('routes.quality_kicker') }}</span><h3>{{ __('routes.quality_title') }}</h3></div></div>
                            @if ($quality)
                                <div class="ar-quality-public-grid">
                                    @foreach ($quality as $key)
                                        <div class="ar-quality-public-item is-confirmed"><span>✓</span><strong>{{ __("routes.quality.{$key}") }}</strong></div>
                                    @endforeach
                                </div>
                            @endif
                            @if (filled($trail->official_source_url))
                                <a class="ar-passport-source-link" href="{{ RoutePresenter::externalUrl($trail->official_source_url) }}" target="_blank" rel="noopener">{{ __('routes.official_source') }}</a>
                            @endif
                        </section>
                    @endif

                    @if ($hasPartners)
                        <section class="ar-passport-panel">
                            <div class="ar-passport-panel-head"><div><span>{{ __('routes.partners_kicker') }}</span><h3>{{ __('routes.partners_title') }}</h3></div><strong>{{ $partners->count() }}</strong></div>
                            <div class="ar-passport-partners">
                                @foreach ($partners as $card)
                                    @php($logo = RoutePresenter::imageUrl($card['org']->logo, 'thumbnail'))
                                    <a href="{{ lroute('ecosystem.show', $card['org']) }}" class="ar-passport-partner">
                                        @if ($logo)
                                            <img src="{{ $logo }}" alt="{{ $card['org']->tr('title') }}" loading="lazy" decoding="async">
                                        @else
                                            <span class="ar-partner-fallback">{{ RoutePresenter::initial($card['org']->tr('title')) }}</span>
                                        @endif
                                        <div><small>{{ $card['primary'] ? __('routes.partner_primary') : __('routes.partner_secondary') }}</small><strong>{{ $card['org']->tr('title') }}</strong><p>{{ $card['description'] }}</p></div><b>→</b>
                                    </a>
                                @endforeach
                            </div>
                        </section>
                    @endif
                </div>
            @endif

            @if ($connected)
                <section class="ar-passport-panel ar-connected-content-panel ar-connected-content-shared">
                    <div class="ar-passport-panel-head ar-connected-head">
                        <div>
                            <span>{{ __('routes.connected_kicker') }}</span>
                            <h3>{{ __('routes.connected_title') }}</h3>
                        </div>
                    </div>
                    <div class="alt-eco-connected-dynamic is-trail-passport">
                        @foreach ($connected as $group => $items)
                            @php($icon = ['routes' => '🥾', 'actions' => '🌿', 'guides' => '📚', 'articles' => '✦'][$group] ?? '✦')
                            <section class="alt-eco-connected-group alt-eco-connected-{{ $group }}">
                                <div class="alt-eco-connected-group-head"><span>{{ $icon }}</span><h3>{{ __("routes.connected_groups.{$group}") }}</h3><b>{{ count($items) }}</b></div>
                                <div class="alt-eco-connected-cards">
                                    @foreach ($items as $item)
                                        <a class="alt-eco-connected-card" href="{{ $item['url'] }}">
                                            <div class="alt-eco-connected-media">
                                                @if ($item['image'])
                                                    <img src="{{ $item['image'] }}" alt="{{ $item['title'] }}" loading="lazy" decoding="async">
                                                @else
                                                    <span>{{ $icon }}</span>
                                                @endif
                                            </div>
                                            <div class="alt-eco-connected-copy"><small>{{ $date($item['date'], 'DD MMM YYYY') }}</small><strong>{{ $item['title'] }}</strong>@if ($item['excerpt'])<p>{{ $item['excerpt'] }}</p>@endif<em>{{ __('routes.connected_view') }}</em></div>
                                        </a>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($timeline->isNotEmpty())
                <section class="ar-passport-panel ar-passport-timeline-panel">
                    <div class="ar-passport-panel-head"><div><span>{{ __('routes.timeline_kicker') }}</span><h3>{{ __('routes.timeline_title') }}</h3></div><strong>{{ __('routes.timeline_count', ['count' => $timeline->count()]) }}</strong></div>
                    <div class="ar-passport-timeline">
                        @foreach ($timeline as $event)
                            <article class="ar-passport-event">
                                <div class="ar-event-dot"></div>
                                <time @if ($event->date) datetime="{{ $event->date->toDateString() }}" @endif>{{ $date($event->date, 'DD MMM YYYY') ?? __('routes.timeline_no_date') }}</time>
                                <div>
                                    <small>{{ $timelineOrgs[$event->organization_id]?->tr('title') ?? __('routes.timeline_default_org') }}</small>
                                    <h4>{{ $event->title ?: __('routes.timeline_default_title') }}</h4>
                                    @if (filled($event->description))<p>{!! nl2br(e($event->description)) !!}</p>@endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($source === 'certified' && ($certLabel || $certs->isNotEmpty()))
                <section class="ar-passport-panel ar-passport-cert-panel">
                    <div class="ar-passport-panel-head"><div><span>{{ __('routes.cert_kicker') }}</span><h3>{{ __('routes.cert_title') }}</h3></div><strong>★</strong></div>
                    <div class="ar-cert-public-grid">
                        @if ($certLabel)
                            <article><span>★</span><div><small>{{ __('routes.cert_main') }}</small><h4>{{ $certLabel }}</h4>@if (filled($trail->certification_body))<p>{{ $trail->certification_body }}</p>@endif</div></article>
                        @endif
                        @foreach ($certs as $cert)
                            <article><span>✓</span><div>
                                <small>{{ $cert->date ? \Illuminate\Support\Carbon::parse($cert->date)->year : __('routes.cert_default_year') }}</small>
                                <h4>{{ $cert->title ?: __('routes.cert_default_title') }}</h4>
                                @if (filled($cert->issuer))<p>{{ $cert->issuer }}</p>@endif
                                @if (filled($cert->url))<a href="{{ RoutePresenter::externalUrl($cert->url) }}" target="_blank" rel="noopener">{{ __('routes.cert_view') }}</a>@endif
                            </div></article>
                        @endforeach
                    </div>
                </section>
            @endif

            <div class="ar-passport-disclaimer"><span>ⓘ</span><p>{{ $source === 'certified' ? __('routes.disclaimer_certified') : __('routes.disclaimer_official') }}</p></div>
        </div>
    @endif
    </div>
</section>
