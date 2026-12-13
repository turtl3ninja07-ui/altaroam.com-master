@php
    use App\Support\Community\Img;

    $fallbackFeatured = 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?auto=format&fit=crop&w=1800&q=80';
    $fallbackUpcoming = 'https://images.unsplash.com/photo-1501555088652-021faa106b9b?auto=format&fit=crop&w=900&q=80';
    $fallbackReport = 'https://images.unsplash.com/photo-1522163182402-834f871fd851?auto=format&fit=crop&w=1200&q=80';
@endphp
<x-layouts.site :title="__('actions.page_title')" :description="__('actions.page_description')"
                body-class="wp-singular page-template-default page page-id-3101 wp-custom-logo wp-embed-responsive wp-theme-altaroam">
<div class="entry-content alignfull wp-block-post-content is-layout-flow">
<section class="ar-da-page">

    <section class="ar-da-hero">
        <div class="ar-da-container ar-da-hero-inner">
            <x-site.ae-tabs active="actions" />
            <span>{{ __('actions.hero_kicker') }}</span>
            <h1>{{ __('actions.hero_title') }}</h1>
            <p>{{ __('actions.hero_text') }}</p>

            <div class="ar-da-actions">
                <a href="#upcoming-actions">{{ __('actions.hero_upcoming') }}</a>
                <a href="#reports">{{ __('actions.hero_reports') }}</a>
            </div>
        </div>
    </section>

    @if ($featured)
        @php
            $url = lroute('actions.show', $featured);
            $thumb = Img::media($featured->thumbnail) ?? $fallbackFeatured;
        @endphp
        <section class="ar-da-featured">
            <div class="ar-da-container ar-da-featured-grid">

                <a class="ar-da-featured-image" href="{{ $url }}" style="background-image:url('{{ $thumb }}');">
                    <span>{{ __('actions.featured_badge') }}</span>
                </a>

                <div class="ar-da-featured-content">
                    <small>{{ __('actions.featured_kicker') }}</small>
                    <h2>{{ $featured->tr('title') }}</h2>

                    @if ($subtitle = $featured->tr('subtitle'))
                        <p>{{ $subtitle }}</p>
                    @endif

                    <div class="ar-da-meta">
                        @if ($date = $featured->tr('date_label'))<span>📅 {{ $date }}</span>@endif
                        @if ($location = $featured->tr('location'))<span>📍 {{ $location }}</span>@endif
                    </div>

                    <a href="{{ $url }}" class="ar-da-btn-main">{{ __('actions.view_action') }}</a>
                </div>

            </div>
        </section>
    @endif

    <section id="upcoming-actions" class="ar-da-section">
        <div class="ar-da-container">

            <div class="ar-da-section-title">
                <div>
                    <span>{{ __('actions.upcoming_kicker') }}</span>
                    <h2>{{ __('actions.upcoming_title') }}</h2>
                </div>
                <p>{{ __('actions.upcoming_text') }}</p>
            </div>

            <div class="ar-da-upcoming-grid">
                @forelse ($upcoming as $item)
                    <a class="ar-da-upcoming-card" href="{{ lroute('actions.show', $item) }}">
                        <div class="ar-da-upcoming-img" style="background-image:url('{{ Img::media($item->thumbnail, 'large') ?? $fallbackUpcoming }}');">
                            <span>{{ __('actions.upcoming_badge') }}</span>
                        </div>

                        <div class="ar-da-upcoming-content">
                            @if ($date = $item->tr('date_label'))<small>{{ $date }}</small>@endif
                            <h3>{{ $item->tr('title') }}</h3>
                            @if ($location = $item->tr('location'))<p>📍 {{ $location }}</p>@endif
                        </div>
                    </a>
                @empty
                    <div class="ar-da-empty">
                        <h3>{{ __('actions.upcoming_empty_title') }}</h3>
                        <p>{{ __('actions.upcoming_empty_text') }}</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    @if ($reports->isNotEmpty())
        <section id="reports" class="ar-da-section ar-da-reports-section">
            <div class="ar-da-container">

                <div class="ar-da-section-title">
                    <div>
                        <span>{{ __('actions.reports_kicker') }}</span>
                        <h2>{{ __('actions.reports_title') }}</h2>
                    </div>
                    <p>{{ __('actions.reports_text') }}</p>
                </div>

                <div class="ar-da-reports-stack">
                    @foreach ($reports as $item)
                        @php $url = lroute('actions.show', $item); @endphp
                        <article class="ar-da-report-row">
                            <a href="{{ $url }}" class="ar-da-report-photo" style="background-image:url('{{ Img::media($item->thumbnail, 'large') ?? $fallbackReport }}');">
                                <span>{{ __('actions.report_badge') }}</span>
                            </a>

                            <div class="ar-da-report-text">
                                @if ($date = $item->tr('date_label'))<small>{{ $date }}</small>@endif
                                <h3><a href="{{ $url }}">{{ $item->tr('title') }}</a></h3>

                                @if ($subtitle = $item->tr('subtitle'))
                                    <p>{{ $subtitle }}</p>
                                @endif

                                <a href="{{ $url }}" class="ar-da-read">{{ __('actions.read_report') }}</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="ar-da-community-cta">
        <div class="ar-da-container">
            <h2>{{ __('actions.cta_title') }}</h2>
            <p>{{ __('actions.cta_text') }}</p>
            <a href="{{ lroute('contact') }}">{{ __('actions.cta_button') }}</a>
        </div>
    </section>

</section>
</div>
</x-layouts.site>
