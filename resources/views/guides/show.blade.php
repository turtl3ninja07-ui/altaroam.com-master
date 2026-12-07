@php
    use App\Support\Guides\MediaSize;
    use Illuminate\Support\Facades\Lang;

    $title = $guide->tr('title');
    $subtitle = $guide->tr('subtitle');
    $url = lroute('guides.show', $guide);
    $image = MediaSize::url($guide->thumbnail);
    $date = ($guide->published_at ?? $guide->created_at)?->locale(app()->getLocale())->isoFormat('DD MMMM YYYY');
    $badge = $guide->category && Lang::has("guides.categories.{$guide->category}")
        ? __("guides.categories.{$guide->category}")
        : __('guides.badge_fallback');
    $author = $guide->author;
    $authorName = $author?->display_name ?: $author?->username ?: 'AltaRoam';
    $avatar = MediaSize::url($author?->avatar, 'thumbnail');
    $tocSections = $sections->filter(fn ($s) => filled($s->tr('title')));
    // Source text is a plain textarea on the legacy site (wpautop)
    $sourceHtml = $source
        ? (preg_match('/<(p|br|ul|ol|a|strong|em)\b/i', $source['text'])
            ? \App\Support\Community\Html::clean($source['text'])
            : collect(preg_split("/\R{2,}/", trim($source['text'])))->map(fn ($p) => '<p>'.nl2br(e($p)).'</p>')->implode(''))
        : null;
@endphp
<x-layouts.site
    :title="$guide->tr('seo_title') ?: $title"
    :description="$guide->tr('seo_description') ?: ($subtitle ?: strip_tags((string) $guide->tr('excerpt')))"
    :og-image="$image"
    body-class="wp-singular guides-template-default single single-guides postid-{{ $guide->id }}">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <article class="alt-single-guide">

            <section class="alt-single-guide-hero">
                @if ($image)
                    <img src="{{ $image }}" alt="{{ $title }}" fetchpriority="high" decoding="async">
                @endif
                <div class="alt-single-guide-overlay"></div>

                <div class="alt-single-guide-hero-content">
                    <div class="alt-single-guide-meta-top">
                        <span class="alt-guide-badge">{{ $badge }}</span>
                        @if ($date)
                            <span class="alt-guide-date">{{ $date }}</span>
                        @endif
                    </div>

                    <h1>{{ $title }}</h1>

                    @if (filled($subtitle))
                        <p class="alt-single-guide-excerpt">{{ $subtitle }}</p>
                    @endif
                </div>
            </section>

            <section class="alt-single-guide-body">
                <div class="alt-single-guide-main" role="main">
                    @forelse ($sections as $section)
                        @php
                            $boxType = $section->box_type;
                            $boxContent = $section->tr('box_content');
                            $sectionImage = $section->image_media_id ? $sectionImages->get($section->image_media_id) : null;
                        @endphp
                        <section id="guide-section-{{ $section->position }}" class="alt-guide-section">
                            <div class="alt-guide-section-label">{{ str_pad((string) $section->position, 2, '0', STR_PAD_LEFT) }}</div>

                            @if (filled($section->tr('title')))
                                <h2>{{ $section->tr('title') }}</h2>
                            @endif

                            @if ($sectionImage)
                                <div class="alt-guide-section-image">
                                    <img src="{{ MediaSize::url($sectionImage) }}" alt="{{ $sectionImage->alt }}" loading="lazy">
                                </div>
                            @endif

                            @if (filled($section->tr('content')))
                                <div class="alt-guide-section-content">{!! $section->tr('content') !!}</div>
                            @endif

                            @if (in_array($boxType, ['tip', 'warning', 'advice'], true) && filled($boxContent))
                                <div class="alt-guide-note alt-guide-note-{{ $boxType }}">
                                    <strong>{{ __("guides.box.{$boxType}") }}</strong>
                                    <div>{!! $boxContent !!}</div>
                                </div>
                            @endif
                        </section>
                    @empty
                        {!! $guide->tr('body') !!}
                    @endforelse

                    @if ($source && $sections->isNotEmpty())
                        <section class="alt-guide-source" aria-label="{{ __('guides.source_aria') }}">
                            <div class="alt-guide-source-mark">
                                @if ($source['logo'])
                                    <img src="{{ $source['logo'] }}" alt="{{ $source['name'] }}" loading="lazy">
                                @else
                                    <span aria-hidden="true">{{ mb_substr($source['name'], 0, 1) }}</span>
                                @endif
                            </div>

                            <div class="alt-guide-source-copy">
                                <span class="alt-guide-source-kicker">{{ __('guides.source_kicker') }}</span>
                                <h3>{{ $source['name'] }}</h3>
                                @if (filled($sourceHtml))
                                    <div class="alt-guide-source-text">{!! $sourceHtml !!}</div>
                                @endif
                            </div>

                            @if ($source['url'])
                                <a class="alt-guide-source-link" href="{{ $source['url'] }}" target="_blank" rel="noopener">
                                    {{ __('guides.source_link') }} <span aria-hidden="true">→</span>
                                </a>
                            @endif
                        </section>
                    @endif
                </div>

                <aside class="alt-single-guide-sidebar">
                    @if ($guide->show_navigator && $sections->isNotEmpty())
                        @if ($tocSections->isNotEmpty())
                            <div class="alt-guide-sidebar-box alt-guide-toc-box">
                                <h3>{{ __('guides.toc') }}</h3>
                                <ol class="alt-guide-toc"
                                    x-data
                                    @click="const a = $event.target.closest('a[href^=\'#\']'); const t = a && document.querySelector(a.getAttribute('href')); if (t) { $event.preventDefault(); window.scrollTo({ top: t.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' }); history.replaceState(null, '', a.getAttribute('href')); }">
                                    @foreach ($tocSections as $section)
                                        <li><a href="#guide-section-{{ $section->position }}">{{ $section->tr('title') }}</a></li>
                                    @endforeach
                                </ol>
                            </div>
                        @endif

                        <div class="alt-guide-sidebar-box alt-guide-share-box">
                            <h3>{{ __('guides.share') }}</h3>
                            <div class="alt-guide-share-icons" x-data="{ copied: false }">
                                <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($url) }}" target="_blank" rel="noopener" aria-label="{{ __('guides.share_facebook') }}">f</a>
                                <a href="https://twitter.com/intent/tweet?url={{ urlencode($url) }}&text={{ urlencode($title) }}" target="_blank" rel="noopener"><span aria-hidden="true">𝕏</span><span class="ar-sr-only">{{ __('guides.share_x') }}</span></a>
                                <a href="mailto:?subject={{ rawurlencode($title) }}&body={{ rawurlencode($url) }}" aria-label="{{ __('guides.share_email') }}">✉</a>
                                <button type="button"
                                        :aria-label="copied ? @js(__('guides.share_copied')) : @js(__('guides.share_copy'))"
                                        aria-label="{{ __('guides.share_copy') }}"
                                        :title="copied ? @js(__('guides.share_copied')) : @js(__('guides.share_copy'))"
                                        @click="navigator.clipboard?.writeText(@js($url)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })"
                                        x-text="copied ? '✓' : '🔗'">🔗</button>
                            </div>
                        </div>

                        <div class="alt-guide-sidebar-box alt-guide-author-box">
                            <div class="alt-guide-author-avatar">
                                @if ($avatar)
                                    <img src="{{ $avatar }}" class="avatar avatar-90 photo" width="90" height="90" alt="" loading="lazy">
                                @else
                                    <span class="alt-guide-author-initial" aria-hidden="true">{{ mb_substr($authorName, 0, 1) }}</span>
                                @endif
                            </div>
                            <span class="alt-guide-author-label">{{ __('guides.written_by') }}</span>
                            <h3>{{ $authorName }}</h3>
                            <p>{{ __('guides.author_bio') }}</p>
                        </div>
                    @endif

                    @if ($related->isNotEmpty())
                        <div class="alt-guide-sidebar-box">
                            <h3>{{ __('guides.related') }}</h3>
                            @foreach ($related as $item)
                                <a class="alt-related-post" href="{{ lroute('guides.show', $item) }}">
                                    <div class="alt-related-thumb">
                                        @if ($thumb = MediaSize::url($item->thumbnail, 'medium'))
                                            <img src="{{ $thumb }}" alt="" loading="lazy" class="attachment-medium size-medium wp-post-image">
                                        @endif
                                    </div>
                                    <div class="alt-related-content">
                                        <span>{{ ($item->published_at ?? $item->created_at)?->locale(app()->getLocale())->isoFormat('DD MMMM YYYY') }}</span>
                                        <h4>{{ $item->tr('title') }}</h4>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    <div class="alt-guide-sidebar-box alt-guide-newsletter-box">
                        <h3>{{ __('guides.newsletter_title') }}</h3>
                        <p>{{ __('guides.newsletter_sidebar_text') }}</p>
                        <x-site.newsletter source="guide" success="inline" />
                    </div>
                </aside>
            </section>

            <section class="alt-guide-bottom-cta">
                <div>
                    <h3>{{ __('guides.cta_title') }}</h3>
                    <p>{{ __('guides.cta_text') }}</p>
                </div>
                <a href="{{ lroute('routes.index') }}">{{ __('guides.cta_button') }}</a>
            </section>

        </article>
    </div>
</x-layouts.site>
