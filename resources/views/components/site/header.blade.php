{{-- Header markup mirrors the legacy WP header template part so the ported CSS applies unchanged.
     Legacy menu item IDs (3622 = ΠΕΡΙΣΣΟΤΕΡΑ, 3640 = account) are kept as classes for that reason. --}}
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
                    @foreach (config('altaroam.menu.main') as $item)
                        <li @class(['menu-item', 'current-menu-item' => $isActive($item)])>
                            <a href="{{ lroute($item['route']) }}">{{ mb_strtoupper(__($item['label'])) }}</a>
                        </li>
                    @endforeach
                    <li class="menu-item menu-item-has-children menu-item-3622">
                        <a href="#" @click.prevent>{{ mb_strtoupper(__('menu.more')) }}</a>
                        <ul class="sub-menu">
                            @foreach (config('altaroam.menu.more') as $item)
                                <li @class(['menu-item', 'current-menu-item' => $isActive($item)])>
                                    <a href="{{ lroute($item['route']) }}">{{ in_array($item['label'], ['menu.guides', 'menu.ecosystem']) ? __($item['label']) : mb_strtoupper(__($item['label'])) }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                    <li class="menu-item menu-item-3640 alt-menu-account-trigger">
                        <a href="{{ $accountUrl }}" @guest @click.prevent="open = false; $store.auth.open('login')" @endguest>{{ mb_strtoupper($accountLabel) }}</a>
                    </li>
                    <li class="menu-item menu-item-gtranslate menu-item-has-children notranslate">
                        <a href="{{ locale_url($locale) }}" class="gt-current-wrapper notranslate" aria-label="{{ __('menu.language') }}" @click.prevent>
                            <img src="{{ asset("images/flags/{$locale}.svg") }}" width="32" height="32" alt="{{ $locale }}">
                        </a>
                        <ul class="dropdown-menu sub-menu">
                            @foreach (['en' => 'English', 'el' => 'Ελληνικά'] as $code => $name)
                                <li class="menu-item menu-item-gtranslate-child">
                                    <a href="{{ locale_url($code) }}" hreflang="{{ $code }}" lang="{{ $code }}" title="{{ $name }}"
                                       @class(['notranslate', 'gt-current-lang' => $code === $locale])>
                                        <img src="{{ asset("images/flags/{$code}.svg") }}" width="32" height="32" alt="{{ $name }}">
                                    </a>
                                </li>
                            @endforeach
                        </ul>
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
