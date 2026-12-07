{{-- About — port of legacy [altaroam_about_wow] (altaroam-core pages/027). The hidden .ar-stats band is not ported. --}}
@php
    $lines = fn (string $text) => nl2br(e($text), false);
    $up = fn (string $path) => asset('images/site/'.basename($path));
    $valueImages = [
        '2026/05/1000012398.jpg',
        '2026/05/695138332_1612386473197263_2160659511965174848_n.webp',
        '2026/05/IMG_5797-scaled.webp',
        '2026/05/OLYMPOS-4.webp',
    ];
    $gallery = [
        '2026/05/zagori.webp',
        '2026/05/685111705_1306852564891695_5699358360309680205_n.jpg',
        '2026/05/1000005587-scaled.webp',
        '2026/05/1000000842-scaled.webp',
    ];
@endphp
<x-layouts.site :title="__('pages.about.meta_title')" :description="__('pages.about.meta_description')"
                body-class="page page-id-2869 page-about">
    <div class="ar-wow" style="--ar-noise:url('{{ asset('images/noise.svg') }}')">

        <section class="ar-hero" style="--ar-bg-image:url('{{ $up('2020/04/fabio-comparelli-JYjZDhUjaPU-unsplash-1.jpg') }}')">
            <div class="ar-inner">
                <p class="ar-kicker">{{ __('pages.about.kicker') }}</p>
                <h1>{{ __('pages.about.hero_title') }}<br><span>{{ __('pages.about.hero_title_accent') }}</span></h1>
                <p>{{ __('pages.about.hero_text') }}</p>
                <div class="ar-btn-row">
                    <a class="ar-btn ar-btn-primary" href="{{ lroute('routes.index') }}">{{ __('pages.about.cta_routes') }}</a>
                    <a class="ar-btn" href="{{ lroute('guides.index') }}">{{ __('pages.about.cta_guides') }}</a>
                </div>
            </div>
        </section>

        <section class="ar-intro">
            <div class="ar-intro-row">
                <div class="ar-hut" style="--ar-bg-image:url('{{ $up('2026/05/iason-raissis-7NGE4sM-zTE-unsplash-scaled.webp') }}')"></div>
                <div class="ar-intro-text">
                    <div>
                        <p class="ar-kicker">{{ __('pages.about.intro_kicker') }}</p>
                        <h2 class="ar-title">{!! $lines(__('pages.about.intro_title')) !!}</h2>
                        <p class="ar-copy">{{ __('pages.about.intro_text') }}</p>
                        <ul class="ar-checklist">
                            @foreach (__('pages.about.checklist') as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                        <div class="ar-361">
                            <h3><span>{{ __('pages.about.tag') }}</span></h3>
                            <p>{{ __('pages.about.tag_text') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="ar-section">
            <div class="ar-inner">
                <p class="ar-kicker">{{ __('pages.about.values_kicker') }}</p>
                <h2 class="ar-big">{{ __('pages.about.values_title') }}<br><span>{{ __('pages.about.values_title_accent') }}</span></h2>

                <div class="ar-value-grid">
                    @foreach (__('pages.about.values') as $i => $value)
                        <div class="ar-value-card" style="--ar-bg-image:url('{{ $up($valueImages[$i]) }}')">
                            <p class="ar-icon">{{ $value['icon'] }}</p>
                            <h3 class="ar-card-title">{{ $value['title'] }}</h3>
                            <p class="ar-card-copy">{{ $value['text'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="ar-section">
            <div class="ar-inner ar-story-row">
                <div>
                    <p class="ar-kicker">{{ __('pages.about.story_kicker') }}</p>
                    <h2 class="ar-story-title">{!! $lines(__('pages.about.story_title')) !!}</h2>
                    <p class="ar-story-text">{{ __('pages.about.story_text') }}</p>
                </div>

                <div class="ar-gallery">
                    @foreach ($gallery as $i => $image)
                        <img src="{{ $up($image) }}" alt="{{ __('pages.about.gallery')[$i] }}" loading="lazy">
                    @endforeach
                </div>
            </div>
        </section>

        <section class="ar-banner" style="--ar-bg-image:url('{{ $up('2026/05/drew-hastings-0-bpbsuOpsI-unsplash-scaled.webp') }}')">
            <div class="ar-inner">
                <h2>{!! $lines(__('pages.about.banner_title')) !!}</h2>
                <p>{{ __('pages.about.banner_text') }}</p>
            </div>
        </section>

        <section class="ar-final">
            <div class="ar-inner ar-final-row">
                <div class="ar-mark">△△</div>
                <div>
                    <h3>{{ __('pages.about.final_title') }}</h3>
                    <p>{{ __('pages.about.final_text') }}</p>
                </div>
                <a class="ar-btn" href="{{ lroute('contact') }}">{{ __('pages.about.final_cta') }}</a>
            </div>
        </section>

    </div>
</x-layouts.site>
