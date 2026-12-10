{{-- Sidebar (core 083): author, status, organization, safety, share, best season, GPX --}}
@use('App\Support\RoutePresenter')
@php
    $author = $trail->author;
    $socials = $author ? $author->socialLinks->whereIn('network', ['instagram', 'facebook', 'tiktok'])->keyBy('network') : collect();
    // Compact author row: own uploaded avatar, otherwise up to two initials of the display name
    $authorAvatar = $author ? RoutePresenter::imageUrl($author->avatar, 'thumbnail') : null;
    $authorInitials = $author
        ? (collect(preg_split('/[\s._-]+/u', trim((string) $author->display_name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'A')
        : '';
    // Route Status emblem by source, same emoji as the admin (RouteResource): 🏅 certified, 🤝 official partner, 👤 community
    $statusEmblem = match ($source) { 'certified' => '🏅', 'official' => '🤝', default => '👤' };
    $updated = $source !== 'community' && $trail->last_inspection_at
        ? $date($trail->last_inspection_at)
        : ($trail->last_verified_at ? $date($trail->last_verified_at) : $date($trail->updated_at));
    // Best-season strip: month indexes 0-11 parsed from the free-text season ("Άνοιξη – Φθινόπωρο" etc.)
    $seasonMonths = \App\Support\SeasonMonths::months($season);
    $icons = [
        'instagram' => 'M7 2C4.2 2 2 4.2 2 7v10c0 2.8 2.2 5 5 5h10c2.8 0 5-2.2 5-5V7c0-2.8-2.2-5-5-5H7zm0 2h10c1.7 0 3 1.3 3 3v10c0 1.7-1.3 3-3 3H7c-1.7 0-3-1.3-3-3V7c0-1.7 1.3-3 3-3zm11.5 1a1.5 1.5 0 100 3 1.5 1.5 0 000-3zM12 7a5 5 0 100 10 5 5 0 000-10zm0 2a3 3 0 110 6 3 3 0 010-6z',
        'facebook' => 'M13.5 22v-8h2.7l.4-3h-3.1V9.1c0-.9.3-1.6 1.6-1.6H17V4.8c-.3 0-.9-.1-1.8-.1-2.7 0-4.4 1.6-4.4 4.6V11H8v3h2.8v8h2.7z',
        'tiktok' => 'M19 8.2a6.7 6.7 0 01-3.9-1.3V15a5 5 0 11-5-5c.3 0 .7 0 1 .1v2.6a2.6 2.6 0 00-1-.2 2.4 2.4 0 102.4 2.4V2h2.5a4.3 4.3 0 004 4.2v2z',
    ];
@endphp
<aside class="ar-v3-sidebar">
    @if ($author)
        {{-- Compact author row (AltaRoam-Laravel style), first in the sidebar: own avatar if uploaded, otherwise initials --}}
        <div class="ar-v3-author-card ar-v3-author-compact">
            <a href="{{ lroute('passport', ['user' => $author->slug]) }}" class="ar-v3-author-profile-link">
                <span class="ar-v3-author-avatar" aria-hidden="true">
                    @if ($authorAvatar)
                        <img src="{{ $authorAvatar }}" width="52" height="52" alt="" loading="lazy" decoding="async">
                    @else
                        {{ $authorInitials }}
                    @endif
                </span>
                <span class="ar-v3-author-content">
                    <span>{{ __('routes.written_by') }}</span>
                    <strong>{{ $author->display_name }}</strong>
                </span>
            </a>
            @if ($socials->isNotEmpty())
                <div class="ar-v3-author-socials">
                    @foreach (['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok'] as $network => $label)
                        @if ($link = RoutePresenter::externalUrl($socials->get($network)?->url))
                            <a href="{{ $link }}" target="_blank" rel="noopener" aria-label="{{ $label }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="{{ $icons[$network] }}"/></svg>
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    <div class="ar-v3-side-card ar-v3-authority-side-card ar-v3-status-premium ar-status-theme-{{ $source }}">
        <span class="ar-v3-authority-kicker">{{ __('routes.status_kicker') }}</span>
        <h3>{{ $source === 'community' ? __('routes.source.community') : __("routes.status.{$status}") }}</h3>
        <div class="ar-status-emblem ar-status-emblem-{{ $source }}" role="img" aria-label="{{ __("routes.source.{$source}") }}"><span>{{ $statusEmblem }}</span></div>
        @if ($source !== 'community')
            <div class="ar-side-status-table">
                <div><span>{{ __('routes.status_trail') }}</span><strong>{{ __("routes.condition.{$condition}") }}</strong></div>
                <div><span>{{ __('routes.status_marking') }}</span><strong>{{ __("routes.marking.{$marking}") }}</strong></div>
                @if ($quality)
                    <div><span>{{ __('routes.status_quality') }}</span><strong>{{ count($quality) }}/{{ count(__('routes.quality')) }}</strong></div>
                @endif
            </div>
        @else
            <ul class="ar-status-checks">
                @foreach (__('routes.status_checks') as $check)
                    <li>{{ $check }}</li>
                @endforeach
            </ul>
        @endif
        <div class="ar-status-updated"><span>▣</span><div>{{ $source === 'community' ? __('routes.status_updated') : __('routes.status_inspected') }}<strong>{{ $updated }}</strong></div></div>
    </div>

    @if ($manager && $source !== 'community')
        @php($managerLogo = RoutePresenter::imageUrl($manager->logo, 'thumbnail'))
        <div class="ar-v3-side-card ar-v3-organization-card ar-org-theme-{{ $source }}">
            <span class="ar-v3-authority-kicker">{{ __('routes.org_kicker') }}</span>
            <div class="ar-org-card-head">
                @if ($managerLogo)
                    <img src="{{ $managerLogo }}" alt="{{ $managerName }}" loading="lazy" decoding="async">
                @else
                    <div class="ar-org-logo-fallback">{{ RoutePresenter::initial($managerName) }}</div>
                @endif
                <div>
                    <h3>{{ $managerName }}</h3>
                    <p>{{ \App\Http\Controllers\RouteController::orgDescription($manager, 22) }}</p>
                </div>
            </div>
            <div class="ar-org-card-stats">
                <span>{{ __('routes.org_routes') }}</span>
                <strong>{{ $managerRoutesCount }}</strong>
            </div>
            <a class="ar-org-card-button" href="{{ lroute('ecosystem.show', $manager) }}">{{ __('routes.org_view') }}</a>
        </div>
    @endif

    {{-- Best season: 12-month strip (AltaRoam-Laravel style), months read from the free-text season field --}}
    <div class="ar-v3-side-card ar-v3-season-card">
        <h3>{{ __('routes.season_title') }}</h3>
        <div class="ar-season-boxes" role="list" aria-label="{{ __('routes.season_title') }}">
            @foreach (__('routes.season_months') as $i => $monthName)
                @php($good = in_array($i, $seasonMonths, true))
                <span role="listitem" @class(['is-good' => $good]) title="{{ $monthName }}{{ $good ? __('routes.season_good') : '' }}" aria-label="{{ $monthName }}{{ $good ? __('routes.season_good') : '' }}">{{ mb_substr($monthName, 0, 1) }}</span>
            @endforeach
        </div>
        <p class="ar-season-text">{{ $season ?: __('routes.season_none') }}</p>
    </div>

    {{-- "Share my hike" plan form (resources/views/safety/hike/form) --}}
    @includeIf('safety.hike.form')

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

    @if ($gpxUrl)
        <div class="ar-v3-side-card ar-v3-gpx-card">
            <h3>{{ __('routes.gpx_title') }}</h3>
            <p>{{ __('routes.gpx_text') }}</p>
            <a href="{{ $gpxUrl }}" class="ar-v3-gpx-btn">{{ __('routes.download_gpx') }}</a>
        </div>
    @endif
</aside>
