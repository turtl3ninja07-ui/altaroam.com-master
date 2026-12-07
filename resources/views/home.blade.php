{{-- Homepage — port of legacy [altaroam_home_v2] (altaroam-core home/032). Markup and class names are kept 1:1. --}}
@php
    // Editable copy (pages.blocks of page 2988) → lang/{locale}/home.php fallback
    $t = fn (string $key) => $copy[$key] ?? __("home.{$key}");
    // Greek display caps drop the tonos (ΑΝΑΚΑΛΥΨΕ, not ΑΝΑΚΆΛΥΨΕ), like the hard-coded legacy strings
    $up = fn (string $text) => mb_strtoupper(preg_replace('/\p{Mn}/u', '', Normalizer::normalize($text, Normalizer::FORM_D)));
    $lines = fn (string $text) => nl2br(e(trim(str_replace("\r\n", "\n", $text))), false);
    $mediaUrl = function ($media, string $size = 'large') {
        if (! $media) {
            return null;
        }
        $file = $media->sizes[$size]['file'] ?? null;
        $dir = dirname($media->path);

        return upload_url($file ? ($dir === '.' ? $file : "{$dir}/{$file}") : $media->path);
    };
    $bgImage = function (string $key) use ($copy, $mediaUrl) {
        $id = (int) ($copy[$key] ?? 0);
        $url = $id > 0 ? $mediaUrl(isset($bgMedia) ? $bgMedia->get($id) : \App\Models\Media::find($id), 'full') : null;

        return $url ? "--ar-bg-image:url('{$url}')" : null;
    };
    $accountUrl = auth()->check() ? route('dashboard') : '#';
    $partnerLogos = $partners->filter(fn ($p) => $p->logo)->values();
    $fallbackPartners = [
        ['https://we4all.com/gr/', 'https://res.cloudinary.com/dg7t1nycb/image/upload/v1783699321/we4all_logo_Transparent_mzuhoj.png', 'We4All'],
        ['https://callisto.gr/', 'https://res.cloudinary.com/dg7t1nycb/image/upload/v1782667657/Callisto_Logo_gr_1_wpgfqh.png', 'Καλλιστώ'],
        ['https://trees4greece.com/', 'https://res.cloudinary.com/dg7t1nycb/image/upload/v1781630427/trees4greece_logo_zw8ouc.png', 'Trees4Greece'],
        ['https://saveyourhood.gr/', 'https://res.cloudinary.com/dg7t1nycb/image/upload/v1780744351/logo_circular_green_xedbeg.png', 'Save Your Hood'],
        ['https://www.etheloddrimou.gr/', 'https://res.cloudinary.com/dg7t1nycb/image/upload/v1780744668/ethelontiki_hb7lzz.png', 'Εθ.Ελ.Ο.Δ. Δρυμού'],
    ];
@endphp
<x-layouts.site :title="__('home.meta_title')" body-class="home page page-id-2988 page-home"
                :canonical="lroute('home')">
    <section class="ar-home-v2">

        <section class="ar-v2-hero" style="{{ $bgImage('hero_image_id') }}">
            <div class="ar-v2-container">

                <div class="ar-v2-hero-content">
                    <h1>{!! $lines($t('hero_title')) !!}</h1>
                    <p>{{ $t('hero_text') }}</p>

                    <div class="ar-v2-actions">
                        <a href="{{ lroute('routes.index') }}" class="ar-v2-btn ar-v2-primary">{{ $up($t('hero_primary_label')) }}</a>
                        <a href="{{ $accountUrl }}" class="ar-v2-btn ar-v2-ghost alt-menu-account-trigger"
                           @guest @click.prevent="$store.auth.open('login')" @endguest>{{ $up($t('hero_secondary_label')) }}</a>
                    </div>
                </div>

                <div class="ar-v2-features">
                    <div>
                        <span class="ar-hero-icon ar-map"></span>
                        <strong>{!! $lines(__('home.feature_routes')) !!}</strong>
                    </div>
                    <div>
                        <span class="ar-hero-icon ar-refuge"></span>
                        <strong>{!! $lines(__('home.feature_refuges')) !!}</strong>
                    </div>
                    <div>
                        <span class="ar-hero-icon ar-community"></span>
                        <strong>{!! $lines(__('home.feature_community')) !!}</strong>
                    </div>
                </div>

            </div>
        </section>

        <section class="ar-v2-section">
            <div class="ar-v2-container ar-v2-main-grid">

                <div class="ar-v2-left">

                    <div class="ar-v2-head">
                        <div>
                            <span>{{ $up($t('routes_kicker')) }}</span>
                            <h2>{{ $t('routes_title') }}</h2>
                        </div>
                        <a href="{{ lroute('routes.index') }}">{{ $up(__('home.routes_all')) }}</a>
                    </div>

                    <div class="ar-v2-routes">
                        @forelse ($routes as $route)
                            @php
                                $title = $route->tr('title');
                                $difficulty = $route->difficulty && trans()->has("common.difficulty.{$route->difficulty}")
                                    ? __("common.difficulty.{$route->difficulty}")
                                    : $route->tr('difficulty_raw');
                            @endphp
                            <a class="ar-v2-card" href="{{ lroute('routes.show', $route) }}">
                                <img src="{{ $mediaUrl($route->thumbnail) ?? 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?q=80&w=1200&auto=format&fit=crop' }}"
                                     alt="{{ $title }}" @if ($route->thumbnail?->width) width="{{ $route->thumbnail->width }}" height="{{ $route->thumbnail->height }}" @endif loading="lazy" decoding="async">
                                <span>{{ $title }}</span>
                                <h3>{{ $title }}</h3>
                                <p>
                                    @if ($route->tr('distance_raw'))◎ {{ $route->tr('distance_raw') }}@endif
                                    @if ($difficulty)&nbsp;&nbsp; △ {{ $difficulty }}@endif
                                </p>
                                <b>→</b>
                            </a>
                        @empty
                            <p class="ar-v2-empty">{{ __('home.routes_empty') }}</p>
                        @endforelse
                    </div>

                    <div class="ar-v2-start">
                        <div>
                            <span>{{ $up($t('intro_kicker')) }}</span>
                            <h2>{{ $t('intro_title') }}</h2>
                            <p>{{ $t('intro_text') }}</p>
                            <a href="{{ lroute('about') }}">{{ $up($t('intro_button_label')) }}</a>
                        </div>
                    </div>

                </div>

                <aside class="ar-v2-refuges">
                    <h4 aria-level="3">{{ $up(__('home.refuges_kicker')) }}</h4>

                    @forelse ($refuges as $refuge)
                        <div class="ar-v2-refuge-card">
                            <div class="ar-v2-refuge-img">⌂</div>
                            <div>
                                <strong>{{ $refuge->tr('title') }}</strong>
                                @if (filled($refuge->tr('mountain')))<p>{{ $refuge->tr('mountain') }}</p>@endif
                                @if (filled($refuge->elevation_raw))<small>⌖ {{ $refuge->elevation_raw }}</small>@endif
                            </div>
                        </div>
                    @empty
                        <p class="ar-v2-empty">{{ __('home.refuges_empty') }}</p>
                    @endforelse

                    <a class="ar-v2-all-refuges" href="{{ lroute('refuges.index') }}">{{ $up(__('home.refuges_all')) }}</a>
                </aside>

            </div>
        </section>

        <section class="ar-v2-info-wrap">
            <div class="ar-v2-container">
                <div class="ar-v2-info">

                    <a href="{{ lroute('refuges.index') }}">
                        <i class="ar-icon-house"></i>
                        <div>
                            <h3>{{ __('home.info_refuges_title') }}</h3>
                            <p>{{ __('home.info_refuges_text') }}</p>
                            <span>{{ $up(__('home.info_refuges_link')) }}</span>
                        </div>
                    </a>

                    <a href="{{ lroute('guides.index') }}">
                        <i class="ar-icon-compass"></i>
                        <div>
                            <h3>{{ __('home.info_guides_title') }}</h3>
                            <p>{{ __('home.info_guides_text') }}</p>
                            <span>{{ $up(__('home.info_guides_link')) }}</span>
                        </div>
                    </a>

                    <a href="{{ $accountUrl }}" class="alt-menu-account-trigger" @guest @click.prevent="$store.auth.open('login')" @endguest>
                        <i class="ar-icon-users"></i>
                        <div>
                            <h3>{{ __('home.info_community_title') }}</h3>
                            <p>{{ __('home.info_community_text') }}</p>
                            <span>{{ $up(__('home.info_community_link')) }}</span>
                        </div>
                    </a>

                </div>
            </div>
        </section>

        {{-- "This season" collections + discovery tools (collections/partials/home-season) --}}
        @includeIf('collections.partials.home-season')

        <section class="ar-v2-home-action">
            <div class="ar-v2-container">

                <div class="ar-v2-home-action-head">
                    <div>
                        <span>{{ $up($t('action_kicker')) }}</span>
                        <h2>{{ $t('action_title') }}</h2>
                    </div>
                    <a href="{{ lroute('actions.index') }}">{{ $up(__('home.action_all')) }}</a>
                </div>

                @if ($latestAction)
                    @php
                        $actionTitle = $latestAction->tr('title');
                        $subtitle = $latestAction->tr('subtitle');
                        $excerpt = Str::words(trim(strip_tags((string) $latestAction->tr('excerpt'))), 34, '...');
                    @endphp
                    <a class="ar-v2-action-featured" href="{{ lroute('actions.show', $latestAction) }}">
                        <div class="ar-v2-action-img">
                            <img src="{{ $mediaUrl($latestAction->thumbnail) ?? 'https://images.unsplash.com/photo-1551632811-561732d1e306?q=80&w=1600&auto=format&fit=crop' }}"
                                 alt="{{ $actionTitle }}" @if ($latestAction->thumbnail?->width) width="{{ $latestAction->thumbnail->width }}" height="{{ $latestAction->thumbnail->height }}" @endif loading="lazy" decoding="async">
                            <span>{{ $up(__('home.action_badge')) }}</span>
                        </div>

                        <div class="ar-v2-action-content">
                            <h3>{{ $actionTitle }}</h3>

                            @if (filled($subtitle))
                                <div class="ar-v2-action-subtitle">{{ $subtitle }}</div>
                            @endif
                            @if (filled($excerpt))
                                <p>{{ $excerpt }}</p>
                            @endif

                            <div class="ar-v2-action-meta">
                                @if (filled($latestAction->tr('date_label')))<small>📅 {{ $latestAction->tr('date_label') }}</small>@endif
                                @if (filled($latestAction->tr('location')))<small>📍 {{ $latestAction->tr('location') }}</small>@endif
                            </div>

                            <strong>{{ $up(__('home.action_cta')) }}</strong>
                        </div>
                    </a>
                @else
                    <div class="ar-v2-action-empty">{{ __('home.action_empty') }}</div>
                @endif

            </div>
        </section>

        <section class="ar-home-partners">
            <div class="ar-home-partners-inner">
                <span class="ar-partners-kicker">{{ $up($t('partners_kicker')) }}</span>
                <h2>{{ $t('partners_title') }}</h2>
                <p>{{ $t('partners_text') }}</p>
                <div class="ar-block-partners ar-partners-logo-strip">
                    @forelse ($partnerLogos as $partner)
                        <a class="ar-partner-logo" href="{{ lroute('ecosystem.show', $partner) }}"><img src="{{ $mediaUrl($partner->logo, 'medium') }}" alt="{{ $partner->tr('title') }}" loading="lazy" decoding="async"></a>
                    @empty
                        @foreach ($fallbackPartners as [$href, $logo, $name])
                            <a class="ar-partner-logo" href="{{ $href }}" target="_blank" rel="noopener noreferrer"><img src="{{ $logo }}" alt="{{ $name }}" loading="lazy" decoding="async"></a>
                        @endforeach
                    @endforelse
                </div>
            </div>
        </section>

        <section class="ar-v2-community" style="{{ $bgImage('community_image_id') }}">
            <div class="ar-v2-container">
                <span>{{ $up($t('community_kicker')) }}</span>
                <h2>{{ $t('community_title') }}</h2>
                <p>{{ $t('community_text') }}</p>
                <a href="{{ $accountUrl }}" class="alt-menu-account-trigger" @guest @click.prevent="$store.auth.open('login')" @endguest>{{ $up($t('community_button')) }}</a>
            </div>
        </section>

        <section class="ar-v2-newsletter">
            <div class="ar-v2-container">
                <div>
                    <h3>{{ $t('newsletter_title') }}</h3>
                    <p>{{ $t('newsletter_text') }}</p>
                </div>

                <x-site.newsletter source="home" :button="$up(__('home.newsletter_button'))" success="toast" />
            </div>
        </section>

    </section>

    <x-slot:head>
        @php
            // LCP: the hero background (CSS) is discovered late; preload the same URL the CSS resolves
            $heroId = (int) ($copy['hero_image_id'] ?? 0);
            $heroMedia = $heroId > 0 ? (isset($bgMedia) ? $bgMedia->get($heroId) : \App\Models\Media::find($heroId)) : null;
            $heroUrl = $heroMedia ? $mediaUrl($heroMedia, 'full') : 'https://images.unsplash.com/photo-1605649487212-47bdab064df7?q=80&w=2400&auto=format&fit=crop';
        @endphp
        <link rel="preload" as="image" href="{{ $heroUrl }}" fetchpriority="high">
    </x-slot:head>

    <x-slot:after>
        <x-site.home.mobile-entry />
    </x-slot:after>
</x-layouts.site>
