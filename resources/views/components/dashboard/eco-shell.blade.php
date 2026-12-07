@props(['title', 'profiles', 'isPlatform' => false, 'current' => null, 'status' => 'all'])
<x-layouts.site :title="$title" body-class="ar-dashboard-page ar-eco-dashboard-page" :noindex="true">
    <div class="ar-dashboard-wrap alt-eco-dashboard">
        <aside class="ar-dashboard-sidebar" x-data="{ open: false }" :class="{ 'is-open': open }">
            <div class="ar-hub-brand">
                <a class="ar-dashboard-logo" href="{{ lroute('home') }}"><img src="{{ asset(config('altaroam.logo')) }}" alt="AltaRoam"></a>
                <span>AltaRoam EcoSystem · Front-end CMS</span>
                <button type="button" class="ar-hub-toggle" @click="open = !open" :aria-expanded="open" aria-label="{{ __('dashboard.nav.menu') }}">☰</button>
            </div>
            <nav class="ar-hub-nav">
                @if ($isPlatform)
                    <a class="ar-nav-cta" href="{{ route('ecosystem.dashboard.create') }}"><span class="ar-nav-icon">＋</span><span>{{ __('dashboard.eco.new_profile') }}</span></a>
                @endif
                <a @class(['active' => ! $current && $status === 'all']) href="{{ route('ecosystem.dashboard') }}"><span class="ar-nav-icon">⌂</span><span>{{ __('dashboard.nav.overview') }}</span></a>
                <div class="ar-nav-label">{{ __('dashboard.eco.filter') }}</div>
                <div class="ar-eco-filters">
                    @foreach (['all', 'published', 'draft', 'demo', 'hidden'] as $key)
                        <a @class(['active' => ! $current && $status === $key]) href="{{ route('ecosystem.dashboard', $key === 'all' ? [] : ['eco_status' => $key]) }}">{{ __("dashboard.eco.status.{$key}") }}</a>
                    @endforeach
                </div>
                <div class="ar-nav-label">{{ __('dashboard.eco.profiles') }}</div>
                @foreach ($profiles as $profile)
                    <a @class(['active' => $current?->id === $profile->id]) href="{{ route('ecosystem.dashboard.edit', $profile->id) }}">
                        <span class="ar-status-dot status-{{ $profile->dashboard_status ?: 'draft' }}"></span><span>{{ $profile->title }}</span>
                    </a>
                @endforeach
                <div class="ar-nav-label">{{ __('dashboard.nav.account') }}</div>
                <a href="{{ route('dashboard') }}"><span class="ar-nav-icon">↩</span><span>Contributor Hub</span></a>
            </nav>
        </aside>
        <section class="ar-dashboard-main">
            @if (session('status'))
                <div class="ar-alert ar-success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="ar-alert ar-error" role="alert">
                    <strong>{{ __('dashboard.errors.check_form') }}</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            {{ $slot }}
        </section>
    </div>
</x-layouts.site>
