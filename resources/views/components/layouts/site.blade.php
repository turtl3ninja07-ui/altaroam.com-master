@props([
    'title' => null,
    'description' => null,
    'bodyClass' => '',
    'ogImage' => null,
    'canonical' => null,
    'ecosystemCss' => false,
    'noindex' => false,
    'ogType' => 'website',
])
@php
    $locale = app()->getLocale();
    $fullTitle = $title ? "{$title} - AltaRoam" : 'AltaRoam';
    $description = $description ?? __('common.og_description');
    $seo = \App\Support\Seo\SeoPage::current();
    $canonical = $canonical ?? url()->current().(request()->integer('page') > 1 ? '?page='.request()->integer('page') : '');
    $ogImage = $ogImage ?? $seo->image ?? asset(config('altaroam.og_image'));
    $ogType = $ogType === 'website' ? $seo->ogType : $ogType;
@endphp
<!doctype html>
<html lang="{{ $locale === 'el' ? 'el' : 'en-US' }}" prefix="og: https://ogp.me/ns#">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ Str::limit(preg_replace('/\s+/', ' ', strip_tags($description)), 160) }}">
    <meta name="robots" content="{{ $noindex ? 'noindex, follow' : 'index, follow, max-snippet:-1, max-video-preview:-1, max-image-preview:large' }}">
    <link rel="canonical" href="{{ $canonical }}">
    @isset($alternates)
        {{ $alternates }}
    @else
        <link rel="alternate" hreflang="el" href="{{ locale_url('el') }}">
        <link rel="alternate" hreflang="en" href="{{ locale_url('en') }}">
        <link rel="alternate" hreflang="x-default" href="{{ locale_url('el') }}">
    @endisset
    <meta property="og:locale" content="{{ $locale === 'el' ? 'el_GR' : 'en_US' }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:title" content="{{ $title ?? 'AltaRoam' }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:site_name" content="AltaRoam">
    <meta property="og:image" content="{{ $ogImage }}">
    @if ($ogType === 'article' && $seo->published)
        <meta property="article:published_time" content="{{ $seo->published }}">
        <meta property="article:modified_time" content="{{ $seo->modified }}">
    @endif
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset(config('altaroam.favicon')) }}" sizes="32x32">
    <link rel="icon" href="{{ asset(config('altaroam.favicon_192')) }}" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset(config('altaroam.apple_touch_icon')) }}">
    <link rel="manifest" href="{{ url('/?altaroam_pwa_manifest=1') }}">
    <meta name="theme-color" content="#0B1D2A">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="AltaRoam">
    {{-- JSON-LD: site + page graph from App\Support\Seo\SeoPage; views may push extra blocks to the "jsonld" stack --}}
    @unless ($noindex)
        {!! $seo->script($title, $description) !!}
    @endunless
    @stack('jsonld')
    {{ $head ?? '' }}
    @if (app()->isProduction() && config('altaroam.analytics.domain') && in_array(request()->getHost(), [config('altaroam.analytics.domain'), 'www.'.config('altaroam.analytics.domain')], true))
        <script defer data-domain="{{ config('altaroam.analytics.domain') }}" src="{{ config('altaroam.analytics.script') }}"></script>
    @endif
    @fonts
    @vite(array_filter(['resources/css/site.css', $ecosystemCss ? 'resources/css/ecosystem.css' : null, 'resources/js/site.js']))
</head>
<body @class([$bodyClass, 'logged-in' => auth()->check()])
      x-data
      @keydown.escape.window="$store.auth.close()"
      @if (request()->boolean('login') && auth()->guest()) x-init="$store.auth.open('login')" @endif
      @if ($errors->login->any()) x-init="$store.auth.open('login')" @endif
      @if ($errors->register->any()) x-init="$store.auth.open('register')" @endif>
    <a class="ar-skip-link" href="#ar-main">{{ __('common.skip_to_content') }}</a>
    <x-site.header />

    <main id="ar-main" tabindex="-1" {{ $attributes->merge(['class' => 'ar-platform-main']) }}>
        {{ $slot }}
    </main>

    <x-site.footer />
    <x-site.tabbar />
    @guest
        <x-site.auth-popups />
    @endguest
    {{ $after ?? '' }}
</body>
</html>
