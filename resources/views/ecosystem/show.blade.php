@php
    use App\Support\Community\Ecosystem;
    use App\Support\Community\Html;
    use App\Support\Community\Img;

    $p = $profile;
    $title = $organization->tr('title');
    $subtitle = $organization->tr('subtitle');
    $location = $organization->tr('location');
    $partner = $organization->tr('partner_level') ?: 'Listed';
    $show = $p['show'];
    $hasUpper = $show['about'] || $show['timeline'] || $show['achievements'];
    $hasDashboard = $hasUpper || $show['gallery'] || $show['projects'] || $show['connected'] || $show['living'] || $show['cta'];
    $memberTotal = $p['members']->count();
    $canJoin = ! $preview && Route::has('ecosystem.join');
    $joinState = $membership?->status;
@endphp
<x-layouts.site :title="$title" :description="$subtitle ?: strip_tags((string) $organization->tr('body'))" :og-image="$p['hero'] ?? $p['logo']"
                :ecosystem-css="true" :noindex="$preview"
                body-class="wp-singular alt_ecosystem-template-default single single-alt_ecosystem postid-{{ $organization->id }} wp-custom-logo wp-embed-responsive wp-theme-altaroam">
@if ($preview)
    <div class="altaroam-demo-banner" role="status"><strong>{{ __('ecosystem.demo_title') }}</strong><span>{{ __('ecosystem.demo_text') }}</span></div>
@endif
<div class="alt-eco-page">
    <section @class(['alt-eco-hero', 'has-hero-image' => $p['hero'], 'no-hero-image' => ! $p['hero']]) @if ($p['hero']) style="--alt-hero-image:url({{ $p['hero'] }})" @endif>
        <div class="alt-eco-hero-bg"></div>
        <div class="alt-eco-hero-watermark">{{ $title }}</div>
        @if ($p['watermark'])<img class="alt-eco-hero-watermark-img" src="{{ $p['watermark'] }}" alt="" decoding="async">@endif
        <div class="alt-eco-hero-inner">
            @if ($p['logo'])<div class="alt-eco-logo-card"><img src="{{ $p['logo'] }}" alt="{{ $title }}" decoding="async"></div>@endif
            <div class="alt-eco-hero-content">
                <div class="alt-eco-kicker"><span>{{ $p['typeName'] }}</span>@if ($p['categoryName']) · {{ $p['categoryName'] }}@endif · AltaRoam EcoSystem</div>
                <h1>{{ $title }}<span></span></h1>
                @if ($subtitle)<p class="alt-eco-subtitle">{{ $subtitle }}</p>@endif
                <div class="alt-eco-badges">
                    <span class="alt-eco-badge partner">{{ $partner }}</span>
                    @if ($location)<span class="alt-eco-badge location">📍 {{ $location }}</span>@endif
                    @if ($organization->since)<span class="alt-eco-badge since">{{ __('ecosystem.since', ['year' => $organization->since]) }}</span>@endif
                </div>
                @if ($p['keywords'])
                    <div class="alt-eco-keywords">@foreach ($p['keywords'] as $keyword)<span>{{ $keyword }}</span>@endforeach</div>
                @endif
                <div class="alt-eco-actions">
                    @if ($p['ctaUrl'])<a class="alt-eco-btn primary" href="{{ $p['ctaUrl'] }}" target="_blank" rel="noopener">{{ $p['ctaLabel'] }} ↗</a>@endif
                    @foreach ($p['socials'] as $social)
                        <a class="alt-eco-social" href="{{ $social['url'] }}" target="_blank" rel="noopener" aria-label="{{ $social['label'] }}">{{ $social['icon'] }}</a>
                    @endforeach
                    @if ($canJoin)
                        @if ($joinState === 'approved')
                            <span class="alt-eco-join-state">{{ __('ecosystem.join_state_member') }}</span>
                        @elseif ($joinState)
                            <span class="alt-eco-join-state">{{ __('ecosystem.join_state_pending') }}</span>
                        @else
                            @auth
                                <button type="button" class="alt-eco-btn" @click="$dispatch('eco-join-open')">{{ __('ecosystem.join_button') }}</button>
                            @else
                                <button type="button" class="alt-eco-btn" data-account-trigger @click="$store.auth.open('login')">{{ __('ecosystem.join_button') }}</button>
                            @endauth
                        @endif
                    @endif
                </div>
                @if (session('ecosystem_join'))
                    <div class="alt-eco-join-message is-success" role="status" style="margin-top:16px">{{ session('ecosystem_join') }}</div>
                @endif
            </div>
        </div>
    </section>

    <section class="alt-eco-wrap alt-eco-stats-panel">
        @foreach ($p['stats'] as $stat)
            <div @class(['alt-eco-stat', 'is-zero' => $stat['value'] === 0, 'is-filled' => $stat['value'] !== 0])>
                <span class="alt-eco-stat-icon">{!! Ecosystem::STAT_ICONS[$stat['icon']] !!}</span>
                <strong data-count="{{ $stat['value'] }}" x-data="ecoCount({{ $stat['value'] }})">{{ $stat['value'] }}</strong>
                <em>{{ $stat['label'] }}</em>
            </div>
        @endforeach
    </section>

    @if ($p['highlights'])
        <section class="alt-eco-wrap alt-eco-highlights-strip">
            @foreach ($p['highlights'] as $h)
                @php $text = $h['text'] ?? $h['label'] ?? $h['description'] ?? ''; @endphp
                <div class="alt-eco-highlight-card">
                    <span>{{ Ecosystem::icon($h['icon'] ?? 'star') }}</span>
                    <strong>{{ $h['title'] ?? $h['value'] ?? '' }}</strong>
                    @if (filled($text))<em>{!! Html::lines($text) !!}</em>@endif
                    @include('ecosystem.partials.resources', ['resources' => Ecosystem::resources($h)])
                </div>
            @endforeach
        </section>
    @endif

    @if ($hasDashboard || $show['members'])
    <section @class(['alt-eco-wrap', 'alt-eco-unified-dashboard', 'has-members' => $show['members'], 'no-members' => ! $show['members']])>

        @if ($show['members'])
            <aside id="eco-members" class="alt-eco-card alt-eco-members-sidebar alt-eco-members-dashboard-column">
                <div class="alt-eco-members-sidebar-head">
                    <div>
                        <span class="alt-eco-section-kicker">{{ __('ecosystem.members_kicker') }}</span>
                        <h2>{{ $p['membersLabel'] }}</h2>
                        <p>{{ __('ecosystem.members_text') }}</p>
                    </div>
                    <div class="alt-eco-members-total" aria-label="{{ __('ecosystem.members_total_label') }}">
                        <strong>{{ $memberTotal }}</strong>
                        <span>{{ $memberTotal === 1 ? __('ecosystem.member_singular') : __('ecosystem.member_plural') }}</span>
                    </div>
                </div>

                <div class="alt-eco-member-role-summary">
                    @foreach ($p['roleTotals'] as $role => $total)
                        <span class="role-{{ $role }}"><b>{{ $total }}</b> {{ Ecosystem::roleName($role) }}</span>
                    @endforeach
                </div>

                <div class="alt-eco-members-sidebar-list">
                    @foreach ($p['members'] as $member)
                        <a class="alt-eco-member-sidebar-item role-{{ $member->role }}" href="{{ lroute('passport', $member->user) }}">
                            <span class="alt-eco-member-avatar compact">
                                <img src="{{ Img::avatar($member->user, 96) }}" class="avatar avatar-96 photo" width="96" height="96" alt="{{ $member->user->display_name }}" style="border-radius:50%;object-fit:cover;width:96px;height:96px;" loading="lazy">
                                <i aria-hidden="true">✓</i>
                            </span>
                            <span class="alt-eco-member-sidebar-copy">
                                <strong>{{ $member->user->display_name }}</strong>
                                <em class="alt-eco-member-role">{{ Ecosystem::roleName($member->role) }}</em>
                                <small>{{ trans_choice('ecosystem.member_routes', $member->routes, ['count' => $member->routes]) }}</small>
                            </span>
                            <span class="alt-eco-member-sidebar-arrow" aria-hidden="true">→</span>
                        </a>
                    @endforeach
                </div>
            </aside>
        @endif

        <div class="alt-eco-unified-main">
            @if ($hasUpper)
                <div @class(['alt-eco-unified-upper', 'has-timeline' => $show['timeline'], 'no-timeline' => ! $show['timeline']])>
                    <div class="alt-eco-unified-center">
                        @if ($show['about'])
                            <section class="alt-eco-card alt-eco-about">
                                <div class="alt-eco-section-label">{{ __('ecosystem.about_label', ['title' => $title]) }}</div>
                                <h2>{{ __('ecosystem.about_title') }}</h2>
                                @if ($p['body'] !== '')
                                    {!! $p['body'] !!}
                                @else
                                    <p>{{ __('ecosystem.about_empty') }}</p>
                                @endif

                                <div class="alt-eco-story-cards">
                                    <div class="alt-eco-story-card">
                                        <span class="alt-eco-story-icon">✦</span>
                                        <strong>{{ __('ecosystem.mission') }}</strong>
                                        <div class="alt-eco-story-text">{!! $p['mission'] !== '' ? $p['mission'] : '<p>'.e(__('ecosystem.mission_empty')).'</p>' !!}</div>
                                    </div>
                                    <div class="alt-eco-story-card">
                                        <span class="alt-eco-story-icon">◎</span>
                                        <strong>{{ __('ecosystem.vision') }}</strong>
                                        <div class="alt-eco-story-text">{!! $p['vision'] !== '' ? $p['vision'] : '<p>'.e(__('ecosystem.vision_empty')).'</p>' !!}</div>
                                    </div>
                                </div>
                            </section>
                        @endif

                        @if ($show['achievements'])
                            <section id="eco-achievements" class="alt-eco-card alt-eco-achievements">
                                <div class="alt-eco-section-label">{{ __('ecosystem.achievements_label') }}</div>
                                <h2>{{ __('ecosystem.achievements_title') }}</h2>
                                <div class="alt-eco-mini-grid alt-eco-achievements-grid count-{{ min(6, max(1, count($p['achievements']))) }}">
                                    @foreach ($p['achievements'] as $a)
                                        @php $text = $a['text'] ?? $a['label'] ?? $a['description'] ?? ''; @endphp
                                        <div class="alt-eco-achievement-card">
                                            <span class="alt-eco-achievement-icon">{{ Ecosystem::icon($a['icon'] ?? 'star') }}</span>
                                            <strong>{{ $a['title'] ?? $a['value'] ?? '' }}</strong>
                                            @if (filled($text))<p>{!! Html::lines($text) !!}</p>@endif
                                            @include('ecosystem.partials.resources', ['resources' => Ecosystem::resources($a)])
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    </div>

                    @if ($show['timeline'])
                        <aside class="alt-eco-unified-timeline">
                            <section id="eco-timeline" class="alt-eco-card alt-eco-timeline alt-eco-timeline-side" x-data="ecoTimeline">
                                <div class="alt-eco-section-label">{{ __('ecosystem.timeline_label') }}</div>
                                <h2>{{ __('ecosystem.timeline_title') }}</h2>
                                <div class="alt-eco-timeline-actions">
                                    <button type="button" class="alt-eco-timeline-toggle-all" :data-state="expanded ? 'expanded' : 'collapsed'" @click="toggle()"
                                            x-text="expanded ? @js(__('ecosystem.timeline_close_all')) : @js(__('ecosystem.timeline_open_all'))">{{ __('ecosystem.timeline_open_all') }}</button>
                                </div>
                                <div class="alt-eco-timeline-list alt-eco-smart-timeline">
                                    @foreach ($p['timeline'] as $i => $t)
                                        @php
                                            $tTitle = trim((string) ($t['title'] ?? ''));
                                            $year = $t['year'] ?? $tTitle;
                                            $text = $t['text'] ?? $t['description'] ?? '';
                                        @endphp
                                        <details class="alt-eco-timeline-item" @if ($i === 0) open @endif>
                                            <summary><span>{{ $year }}</span>@if ($tTitle !== '')<strong>{{ $tTitle }}</strong>@endif</summary>
                                            <div class="alt-eco-timeline-body">
                                                <p>{!! Html::lines(filled($text) ? $text : $tTitle) !!}</p>
                                                @include('ecosystem.partials.resources', ['resources' => Ecosystem::resources($t, Ecosystem::url($t['url'] ?? $t['link'] ?? null))])
                                            </div>
                                        </details>
                                    @endforeach
                                </div>
                            </section>
                        </aside>
                    @endif
                </div>
            @endif

            @if ($show['gallery'])
                <section id="eco-gallery" class="alt-eco-card alt-eco-gallery alt-eco-main-section"
                         x-data="ecoGallery(@js($p['gallery']->pluck('full')->values()))"
                         @keydown.window.escape="open && close()" @keydown.window.arrow-left="open && prev()" @keydown.window.arrow-right="open && next()">
                    <div class="alt-eco-section-head"><div><span>{{ __('ecosystem.gallery_label') }}</span><h2>{{ __('ecosystem.gallery_title') }}</h2></div></div>
                    <div class="alt-eco-gallery-grid count-{{ $p['gallery']->count() }}">
                        @foreach ($p['gallery'] as $i => $image)
                            <a href="{{ $image['full'] }}" class="alt-eco-gallery-item" data-alt-eco-lightbox="1" aria-label="{{ __('ecosystem.gallery_label') }} {{ $i + 1 }}" @click.prevent="show({{ $i }})"><img src="{{ $image['large'] }}" alt="" loading="lazy"></a>
                        @endforeach
                    </div>
                    <template x-teleport="body">
                        <div class="alt-eco-lightbox" :class="{ 'is-open': open }" @click.self="close()" :aria-hidden="open ? 'false' : 'true'" role="dialog" aria-modal="true" aria-label="{{ __('ecosystem.gallery_label') }}" x-trap="open">
                            <button class="alt-eco-lightbox__close" type="button" aria-label="{{ __('ecosystem.lightbox_close') }}" @click="close()">×</button>
                            <button class="alt-eco-lightbox__prev" type="button" aria-label="{{ __('ecosystem.lightbox_prev') }}" @click="prev()" x-show="images.length > 1" style="display:grid">‹</button>
                            <div class="alt-eco-lightbox__stage">
                                <img class="alt-eco-lightbox__img" alt="" :src="open ? images[current] : ''">
                                <div class="alt-eco-lightbox__counter" x-text="(current + 1) + ' / ' + images.length"></div>
                            </div>
                            <button class="alt-eco-lightbox__next" type="button" aria-label="{{ __('ecosystem.lightbox_next') }}" @click="next()" x-show="images.length > 1" style="display:grid">›</button>
                        </div>
                    </template>
                </section>
            @endif

            @if ($show['projects'])
                <section id="eco-projects" class="alt-eco-card alt-eco-projects alt-eco-main-section">
                    <div class="alt-eco-section-label">{{ __('ecosystem.projects_label') }}</div>
                    <h2>{{ __('ecosystem.projects_title') }}</h2>
                    <div class="alt-eco-mini-grid alt-eco-projects-grid count-{{ min(6, max(1, count($p['projects']))) }}">
                        @foreach ($p['projects'] as $project)
                            @php
                                $text = $project['text'] ?? $project['description'] ?? '';
                                $image = Img::any($project['image_id'] ?? null, 'large') ?? Img::any($project['image_url'] ?? null);
                            @endphp
                            <div class="alt-eco-project-card">
                                @if ($image)<div class="alt-eco-project-cover"><img src="{{ $image }}" alt="" loading="lazy"></div>@endif
                                <div class="alt-eco-project-meta-v1811">
                                    @if (filled($project['type'] ?? null))<span class="alt-eco-project-chip-v1811 is-type">{{ $project['type'] }}</span>@endif
                                    @if (filled($project['status'] ?? null))<span class="alt-eco-project-chip-v1811 is-status">{{ $project['status'] }}</span>@endif
                                </div>
                                <strong class="alt-eco-project-title">{{ $project['title'] ?? '' }}</strong>
                                @if (filled($text))<p>{!! Html::lines($text) !!}</p>@endif
                                @include('ecosystem.partials.resources', ['resources' => Ecosystem::resources($project, Ecosystem::url($project['url'] ?? $project['link'] ?? null))])
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($show['connected'])
                <section class="alt-eco-card alt-eco-content-linked alt-eco-main-section">
                    <div class="alt-eco-section-label">{{ __('ecosystem.connected_label') }}</div>
                    <h2>{{ __('ecosystem.connected_title') }}</h2>
                    @if ($p['hasConnected'])
                        <div class="alt-eco-connected-dynamic is-profile">
                            @foreach ($p['connected'] as $key => $group)
                                @continue($group['items']->isEmpty())
                                <section class="alt-eco-connected-group alt-eco-connected-{{ $key }}">
                                    <div class="alt-eco-connected-group-head"><span>{{ $group['icon'] }}</span><h3>{{ $group['label'] }}</h3><b>{{ $group['items']->count() }}</b></div>
                                    <div class="alt-eco-connected-cards">
                                        @foreach ($group['items'] as $item)
                                            <a class="alt-eco-connected-card" href="{{ $item['url'] }}">
                                                <div class="alt-eco-connected-media">
                                                    @if ($item['image'])<img src="{{ $item['image'] }}" alt="{{ $item['title'] }}" loading="lazy">@else<span>{{ $group['icon'] }}</span>@endif
                                                </div>
                                                <div class="alt-eco-connected-copy">
                                                    <small>{{ $item['date'] }}</small>
                                                    <strong>{{ $item['title'] }}</strong>
                                                    @if ($item['excerpt'])<p>{{ $item['excerpt'] }}</p>@endif
                                                    <em>{{ __('ecosystem.connected_view') }}</em>
                                                </div>
                                            </a>
                                        @endforeach
                                    </div>
                                </section>
                            @endforeach
                        </div>
                    @else
                        <div class="alt-eco-connected-empty">{{ __('ecosystem.connected_empty') }}</div>
                    @endif
                </section>
            @endif

            @if ($show['living'])
                <section class="alt-eco-card alt-eco-living-profile alt-eco-main-section">
                    <div class="alt-eco-section-label">{{ __('ecosystem.living_label') }}</div>
                    <h2>{{ __('ecosystem.living_title') }}</h2>
                    <div class="alt-eco-living-list">
                        @if ($p['projects'])<div><span>🌿</span><strong>{{ __('ecosystem.living_project') }}</strong><p>{{ $p['projects'][0]['title'] ?? '' }}</p></div>@endif
                        @if ($p['achievements'])<div><span>🏆</span><strong>{{ __('ecosystem.living_achievement') }}</strong><p>{{ $p['achievements'][0]['title'] ?? '' }}</p></div>@endif
                        @if ($p['gallery']->isNotEmpty())<div><span>📷</span><strong>Gallery</strong><p>{{ __('ecosystem.living_gallery', ['count' => $p['gallery']->count()]) }}</p></div>@endif
                    </div>
                </section>
            @endif

            @if ($show['cta'])
                <section class="alt-eco-final-cta alt-eco-main-section" @if ($p['ctaWatermark']) style="--alt-eco-cta-watermark:url({{ $p['ctaWatermark'] }})" @endif>
                    <div>
                        <h2>{{ $organization->tr('volunteer_title') ?: __('ecosystem.cta_default_title') }}</h2>
                        <p>{{ trim(strip_tags((string) $organization->tr('volunteer_text'))) ?: __('ecosystem.cta_default_text') }}</p>
                    </div>
                    @if ($p['volunteerUrl'])
                        <a class="alt-eco-btn primary" href="{{ $p['volunteerUrl'] }}" target="_blank" rel="noopener">{{ $organization->tr('volunteer_button') ?: __('ecosystem.cta_default_button') }} →</a>
                    @endif
                </section>
            @endif
        </div>
    </section>
    @endif
</div>

@if ($canJoin && ! $joinState)
    @auth
        <div class="alt-eco-join-modal" x-data="ecoJoin(@js(route('ecosystem.join', $organization)), @js(['error' => __('ecosystem.join_error')]))"
             @eco-join-open.window="show()" @keydown.window.escape="open && close()"
             :class="{ 'is-open': open }" :aria-hidden="open ? 'false' : 'true'" aria-hidden="true">
            <div class="alt-eco-join-backdrop" @click="close()"></div>
            <div class="alt-eco-join-dialog" role="dialog" aria-modal="true" aria-labelledby="alt-eco-join-title">
                <button type="button" class="alt-eco-join-close" @click="close()" aria-label="{{ __('ecosystem.lightbox_close') }}">×</button>
                <span class="alt-eco-join-kicker">AltaRoam EcoSystem</span>
                <h3 id="alt-eco-join-title">{{ __('ecosystem.join_title', ['title' => $title]) }}</h3>
                <p>{{ __('ecosystem.join_text') }}</p>
                <form class="alt-eco-join-form" method="POST" action="{{ route('ecosystem.join', $organization) }}" @submit.prevent="submit($el)">
                    @csrf
                    <label class="alt-eco-join-full"><span>{{ __('ecosystem.join_role') }}</span>
                        <select name="role">
                            <option value="member">{{ Ecosystem::roleName('member') }}</option>
                            <option value="volunteer">{{ Ecosystem::roleName('volunteer') }}</option>
                        </select>
                    </label>
                    <div class="alt-eco-join-actions">
                        <button type="button" class="alt-eco-join-secondary" @click="close()">{{ __('ecosystem.join_cancel') }}</button>
                        <button type="submit" class="alt-eco-join-submit" :disabled="sending || state" x-text="sending ? @js(__('ecosystem.join_sending')) : @js(__('ecosystem.join_submit'))">{{ __('ecosystem.join_submit') }}</button>
                    </div>
                    <div class="alt-eco-join-message" :class="{ 'is-success': message && ok, 'is-error': message && ! ok }" x-text="message" role="status"></div>
                </form>
            </div>
        </div>
    @endauth
@endif
</x-layouts.site>
