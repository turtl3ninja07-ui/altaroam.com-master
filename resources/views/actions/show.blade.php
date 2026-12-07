@php
    use App\Support\Community\Html;
    use App\Support\Community\Img;

    $isReport = $action->type === 'report';
    $title = $action->tr('title');
    $subtitle = $action->tr('subtitle');
    $date = $action->tr('date_label');
    $location = $action->tr('location');
    $participants = $action->tr('participants');
    $duration = $action->tr('duration');
    $level = $action->tr('level');
    $intro = Html::render($action->tr('intro'));
    $learnings = Html::render($action->tr('learnings'));
    $takeaway = Html::render($action->tr('takeaway'));
    $gallery = $action->gallery->map(fn ($image) => $image->src())->filter()->map(fn ($url) => Img::any($url))->values();
    $partnerName = $action->tr('partner_name');
    $partnerLogo = Img::media($action->partnerLogo);
    $hero = Img::media($action->thumbnail)
        ?? 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?auto=format&fit=crop&w=1800&q=80';

    $url = lroute('actions.show', $action);
    $shareUrl = urlencode($url);
    $shareTitle = urlencode($title);

    // The legacy default CTA pointed at the archive by absolute URL; keep it localized
    $ctaUrl = $action->cta_url;
    if (blank($ctaUrl) || preg_match('#^(https?://(www\.)?altaroam\.com)?/draseis/?$#i', trim($ctaUrl))) {
        $ctaUrl = lroute('actions.index');
    }
    $ctaText = $action->tr('cta_text') ?: __('actions.sidebar_cta_button');

    $stats = array_filter([
        'date' => $date,
        'location' => $location,
        'participants' => $participants,
        'duration' => $duration,
        'level' => $level,
    ], 'filled');
@endphp
<x-layouts.site :title="$action->tr('seo_title') ?: $title"
                :description="$action->tr('seo_description') ?: ($subtitle ?: strip_tags((string) $action->tr('excerpt')))"
                :og-image="$hero"
                body-class="wp-singular draseis-template-default single single-draseis postid-{{ $action->id }} wp-custom-logo wp-embed-responsive wp-theme-altaroam">
<div class="entry-content alignfull wp-block-post-content is-layout-flow">
<section class="ar-action-single">

    <section class="ar-action-hero" style="background-image:url('{{ $hero }}');">
        <div class="ar-action-container">
            <div class="ar-action-hero-content">

                <span class="ar-action-label">{{ $isReport ? __('actions.label_report') : __('actions.label_upcoming') }}</span>

                <h1>{{ $title }}</h1>

                @if ($subtitle)
                    <p class="ar-action-subtitle">{{ $subtitle }}</p>
                @endif

                <div class="ar-action-meta">
                    @if ($location)<span>📍 {{ $location }}</span>@endif
                    @if ($date)<span>📅 {{ $date }}</span>@endif
                    @if ($isReport)<span class="ar-action-report-pill">{{ __('actions.report_pill') }}</span>@endif
                </div>

                <div class="ar-action-share">
                    <span>{{ __('actions.share') }}</span>
                    <a target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}">{{ __('actions.share_facebook') }}</a>
                    <a target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?url={{ $shareUrl }}&text={{ $shareTitle }}">{{ __('actions.share_x') }}</a>
                    <a target="_blank" rel="noopener" href="https://wa.me/?text={{ urlencode($title.' '.$url) }}">{{ __('actions.share_whatsapp') }}</a>
                    <a target="_blank" rel="noopener" href="https://t.me/share/url?url={{ $shareUrl }}&text={{ $shareTitle }}">{{ __('actions.share_telegram') }}</a>
                </div>

            </div>
        </div>
    </section>

    @if ($stats)
        <section class="ar-action-strip">
            <div class="ar-action-container ar-action-strip-grid">
                @foreach ($stats as $key => $value)
                    <div class="ar-action-stat"><small>{{ __("actions.stat_{$key}") }}</small><strong>{{ $value }}</strong></div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="ar-action-main">
        <div class="ar-action-container ar-action-layout">

            <div class="ar-action-content">

                @if ($intro !== '')
                    <div class="ar-action-content-box">
                        <h2>{{ $isReport ? __('actions.intro_report') : __('actions.intro_upcoming') }}</h2>
                        <div class="ar-action-editor">{!! $intro !!}</div>
                    </div>
                @endif

                @if ($learnings !== '')
                    <div class="ar-action-content-box">
                        <h2>{{ $isReport ? __('actions.learnings_report') : __('actions.learnings_upcoming') }}</h2>
                        <div class="ar-action-editor">{!! $learnings !!}</div>
                    </div>
                @endif

                @if ($gallery->isNotEmpty())
                    <div class="ar-action-content-box">
                        <h2>{{ __('actions.gallery') }}</h2>
                        <div class="ar-action-gallery">
                            @foreach ($gallery as $image)
                                <a href="{{ $image }}" target="_blank" rel="noopener"><img src="{{ $image }}" alt="AltaRoam" loading="lazy"></a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($takeaway !== '')
                    <div class="ar-action-content-box">
                        <h2>{{ $isReport ? __('actions.takeaway_report') : __('actions.takeaway_upcoming') }}</h2>
                        <div class="ar-action-editor">{!! $takeaway !!}</div>
                    </div>
                @endif

                @if ($partnerName || $partnerLogo)
                    <div class="ar-action-partner">
                        @if ($partnerLogo)
                            <img src="{{ $partnerLogo }}" alt="{{ $partnerName }}" loading="lazy" decoding="async">
                        @endif
                        <div>
                            <small>{{ __('actions.partner') }}</small>
                            <strong>{{ $partnerName }}</strong>
                        </div>
                    </div>
                @endif

            </div>

            <aside class="ar-action-sidebar">

                @if ($stats)
                    <div class="ar-action-sidebar-box">
                        <h3>{{ __('actions.details') }}</h3>
                        <ul>
                            @foreach ($stats as $key => $value)
                                <li><strong>{{ __("actions.detail_{$key}") }}</strong> {{ $value }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="ar-action-sidebar-box ar-action-share-box">
                    <h3>{{ __('actions.share_title') }}</h3>
                    <div class="ar-action-share-icons">
                        <a target="_blank" rel="noopener" aria-label="Facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ $shareUrl }}">f</a>
                        <a target="_blank" rel="noopener" aria-label="X" href="https://twitter.com/intent/tweet?url={{ $shareUrl }}&text={{ $shareTitle }}">x</a>
                        <a target="_blank" aria-label="Email" href="mailto:?subject={{ rawurlencode($title) }}&body={{ rawurlencode($url) }}">✉</a>
                        <button type="button" aria-label="{{ __('actions.copy_link') }}"
                                x-data="{ copied: false }"
                                @click="navigator.clipboard?.writeText(@js($url)); copied = true; setTimeout(() => copied = false, 1600)"
                                x-text="copied ? '✓' : '🔗'">🔗</button>
                    </div>
                </div>

                <div class="ar-action-sidebar-box">
                    <h3>{{ $isReport ? __('actions.sidebar_cta_report') : __('actions.sidebar_cta_upcoming') }}</h3>
                    <p>{{ __('actions.sidebar_cta_text') }}</p>
                    <a href="{{ $ctaUrl }}" class="ar-action-btn">{{ $ctaText }}</a>
                </div>

            </aside>

        </div>
    </section>

</section>
</div>
</x-layouts.site>
