@php
    $url = lroute('guides.show', $guide);
    $image = \App\Support\Guides\MediaSize::url($guide->thumbnail, 'large');
    $label = $guide->category && \Illuminate\Support\Facades\Lang::has("guides.categories.{$guide->category}")
        ? __("guides.categories.{$guide->category}")
        : __('guides.badge_fallback');
    $date = $guide->published_at ?? $guide->created_at;
    $subtitle = $guide->tr('subtitle');
    $summary = filled($subtitle) ? $subtitle : \Illuminate\Support\Str::words(strip_tags((string) $guide->tr('excerpt')), 22, '…');
@endphp
<article class="alt-guide-card">
    <a href="{{ $url }}" class="alt-guide-image" tabindex="-1" aria-hidden="true">
        @if ($image)
            <img src="{{ $image }}" alt="" @if ($eager ?? false) fetchpriority="high" @else loading="lazy" @endif decoding="async"
                 class="attachment-large size-large wp-post-image">
        @else
            <div class="alt-guide-placeholder"></div>
        @endif
        <span class="alt-guide-badge">{{ $label }}</span>
    </a>

    <div class="alt-guide-content">
        <div class="alt-guide-meta">
            @if ($date)
                <span class="alt-guide-date">{{ $date->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</span>
            @endif
            @if (filled($guide->tr('reading_time')))
                <span class="alt-guide-reading">• {{ $guide->tr('reading_time') }}</span>
            @endif
        </div>

        <h2><a href="{{ $url }}">{{ $guide->tr('title') }}</a></h2>

        @if (filled($summary))
            <p>{{ $summary }}</p>
        @endif

        <a class="alt-guide-read" href="{{ $url }}">{{ __('guides.read_more') }}</a>
    </div>
</article>
