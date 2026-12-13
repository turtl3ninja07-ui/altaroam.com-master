{{-- Header markup mirrors the legacy WP header template part so the ported CSS applies.
     Slim menu (2026-12): five main items on desktop; on phones a bottom tab bar (x-site.tabbar)
     and a short ☰ panel with the rest. Styles: resources/css/site/nav-slim.css. --}}
@php
    $isActive = fn (array $item) => request()->routeIs(...collect([$item['route'], ...($item['active'] ?? [])])->flatMap(fn ($n) => [$n, "en.{$n}"])->all());
    $accountUrl = auth()->check() ? route('dashboard') : '#';
    $accountLabel = auth()->check() ? __('menu.dashboard') : __('menu.account');
    $locale = app()->getLocale();
@endphp
<header class="ar-block-header" x-data="{ open: false }">
    <div class="ar-block-header-inner">
        <div class="wp-block-site-logo">
            <a href="{{ lroute('home') }}" class="custom-logo-link" rel="home">
                <img width="346" height="90" src="{{ asset(config('altaroam.logo')) }}" class="custom-logo" alt="AltaRoam"
                     srcset="{{ asset(config('altaroam.logo')) }} 538w, {{ asset('images/site/logo-300x78.png') }} 300w"
                     sizes="(max-width: 346px) 100vw, 346px">
            </a>
        </div>

        <nav class="ar-primary-nav ar-block-nav" :class="{ 'is-open': open }" aria-label="{{ __('menu.primary') }}"
             @click.outside="open = false" @keydown.escape="open = false; $refs.toggle.focus()">
            <button class="ar-primary-menu-toggle" type="button" x-ref="toggle" :aria-expanded="open.toString()"
                    aria-controls="ar-primary-menu" @click="open = !open">
                <span class="screen-reader-text">{{ __('menu.open') }}</span>
                <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
            </button>
            <div class="ar-primary-menu-panel" id="ar-primary-menu">
                <ul class="ar-primary-menu-list">
                    {{-- Desktop: the five main pages. On phones they are in the bottom tab bar (x-site.tabbar). --}}
                    @foreach (config('altaroam.menu.main') as $item)
                        <li @class(['menu-item', 'ar-nav-main', 'current-menu-item' => $isActive($item)])>
                            <a href="{{ lroute($item['route']) }}" @if ($isActive($item)) aria-current="page" @endif>{{ mb_strtoupper(__($item['label'])) }}</a>
                        </li>
                    @endforeach
                    {{-- Phone ☰ panel only: the pages that are not in the tab bar, in two groups --}}
                    @foreach (config('altaroam.menu.mobile') as $group => $items)
                        <li class="ar-nav-group">
                            <span class="ar-nav-group-label">{{ __($group) }}</span>
                            <ul class="ar-nav-group-list">
                                @foreach ($items as $item)
                                    <li @class(['ar-nav-group-item', 'is-current' => $isActive($item)])>
                                        <a href="{{ lroute($item['route']) }}" @if ($isActive($item)) aria-current="page" @endif>{{ __($item['label']) }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                    <li class="ar-nav-lang notranslate" aria-label="{{ __('menu.language') }}">
                        @foreach (['el' => 'Ελληνικά', 'en' => 'English'] as $code => $name)
                            <a href="{{ locale_url($code) }}" hreflang="{{ $code }}" lang="{{ $code }}" title="{{ $name }}"
                               @class(['notranslate', 'is-current' => $code === $locale]) @if ($code === $locale) aria-current="true" @endif>{{ strtoupper($code) }}</a>
                        @endforeach
                    </li>
                </ul>
            </div>
        </nav>

        <div class="ar-header-actions">
            <form class="ar-header-search ar-legacy-search" role="search" method="get" action="{{ lroute('search') }}">
                <div class="wp-block-search__inside-wrapper">
                    <label class="screen-reader-text" for="ar-header-search">{{ __('menu.search') }}</label>
                    <input id="ar-header-search" type="search" name="q" value="{{ request()->routeIs('search', 'en.search') && is_string(request('q')) ? request('q') : '' }}">
                    <button type="submit" aria-label="{{ __('menu.search') }}">
                        <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="m19.46 18.05-3.91-3.91a7 7 0 1 0-1.41 1.41l3.91 3.91a1 1 0 0 0 1.41-1.41ZM5 10a5 5 0 1 1 10 0 5 5 0 0 1-10 0Z"/></svg>
                    </button>
                </div>
            </form>
            <a class="ar-legacy-account alt-menu-account-trigger" href="{{ $accountUrl }}" @guest @click.prevent="$store.auth.open('login')" @endguest>{{ $accountLabel }}</a>
        </div>
    </div>
</header>
