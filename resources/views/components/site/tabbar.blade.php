{{-- Bottom tab bar for phones and tablets (≤1180px), like the AltaRoam app. Hidden on desktop. Styles: nav-slim.css --}}
@php
    $on = fn (string ...$names) => request()->routeIs(...collect($names)->flatMap(fn ($n) => [$n, "en.{$n}"])->all());
    $tabs = [
        ['route' => 'home', 'label' => __('menu.home'), 'active' => $on('home'),
         'icon' => '<path d="M3 11l9-7 9 7v9h-6v-6H9v6H3z"/>'],
        ['route' => 'routes.index', 'label' => __('menu.routes'), 'active' => $on('routes.*'),
         'icon' => '<path d="M4 20c4-2 4-8 8-8s4 6 8 4"/><circle cx="6" cy="6" r="2"/>'],
        ['route' => 'refuges.index', 'label' => __('menu.refuges'), 'active' => $on('refuges.*'),
         'icon' => '<path d="M3 20 12 5l9 15z"/><path d="M10 20v-5h4v5"/>'],
        ['route' => 'trips.plan', 'label' => __('menu.tab_plan'), 'active' => $on('trips.*'),
         'icon' => '<path d="m9 4 6 2 6-2v16l-6 2-6-2-6 2V6z"/><path d="M9 4v16M15 6v16"/>'],
    ];
@endphp
<nav class="ar-tabbar" aria-label="{{ __('menu.tabbar') }}">
    @foreach ($tabs as $tab)
        <a href="{{ lroute($tab['route']) }}" @class(['ar-tab', 'is-active' => $tab['active']]) @if ($tab['active']) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $tab['icon'] !!}</svg>
            <span>{{ $tab['label'] }}</span>
        </a>
    @endforeach
    @auth
        <a href="{{ route('dashboard') }}" @class(['ar-tab', 'is-active' => $on('dashboard', 'dashboard.*')])>
    @else
        <a href="{{ lroute('home', ['login' => 1]) }}" class="ar-tab" @click.prevent="$store.auth.open('login')">
    @endauth
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/></svg>
            <span>{{ __('menu.tab_me') }}</span>
        </a>
</nav>
