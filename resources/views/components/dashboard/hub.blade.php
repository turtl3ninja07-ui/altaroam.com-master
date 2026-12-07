@props(['title', 'section' => 'home', 'user'])
@php
    use App\Support\Community\Img;
    $navClass = fn (array $sections) => in_array($section, $sections, true) ? 'active' : '';
    $roleLabel = __('dashboard.roles.'.($user->role ?: 'member'));
    $hasEcosystem = $user->canModerate() || $user->organizations()->wherePivot('status', 'approved')->wherePivotIn('role', \App\Models\Organization::MANAGER_ROLES)->exists();
@endphp
<x-layouts.site :title="$title" body-class="ar-dashboard-page" :noindex="true">
    <div class="ar-dashboard-wrap ar-contributor-hub">
        <aside class="ar-dashboard-sidebar" x-data="{ open: false }" :class="{ 'is-open': open }">
            <div class="ar-hub-brand">
                <a class="ar-dashboard-logo" href="{{ lroute('home') }}"><img src="{{ asset(config('altaroam.logo')) }}" alt="AltaRoam"></a>
                <span>Contributor Hub</span>
                <button type="button" class="ar-hub-toggle" @click="open = !open" :aria-expanded="open" aria-label="{{ __('dashboard.nav.menu') }}">☰</button>
            </div>

            <div class="ar-hub-profile-card">
                <img src="{{ Img::avatar($user) }}" alt="{{ $user->display_name }}">
                <div>
                    <strong>{{ $user->display_name }}</strong>
                    <span>{{ $roleLabel }}</span>
                </div>
            </div>

            <nav class="ar-hub-nav">
                <a class="{{ $navClass(['home']) }}" href="{{ route('dashboard') }}"><span class="ar-nav-icon">⌂</span><span>{{ __('dashboard.nav.overview') }}</span></a>
                <div class="ar-nav-label">{{ __('dashboard.nav.content') }}</div>
                <a class="{{ $navClass(['routes', 'edit-route']) }}" href="{{ route('dashboard.routes.index') }}"><span class="ar-nav-icon">⌖</span><span>{{ __('dashboard.nav.routes') }}</span></a>
                <a class="{{ $navClass(['add-route']) }}" href="{{ route('dashboard.routes.create') }}"><span class="ar-nav-icon">＋</span><span>{{ __('dashboard.nav.new_route') }}</span></a>
                @if ($hasEcosystem)
                    <a class="{{ $navClass(['ecosystem']) }}" href="{{ route('ecosystem.dashboard') }}"><span class="ar-nav-icon">◎</span><span>EcoSystem</span></a>
                @else
                    <span class="ar-nav-disabled"><span class="ar-nav-icon">◎</span><span>EcoSystem</span><em>{{ __('dashboard.nav.soon') }}</em></span>
                @endif
                @if ($hasEcosystem)
                    <a class="{{ $navClass(['events']) }}" href="{{ route('dashboard.events.index') }}"><span class="ar-nav-icon">✺</span><span>{{ __('events.dashboard.nav') }}</span></a>
                @endif
                @if (\App\Http\Controllers\Dashboard\RefugeManagerController::managesAny($user))
                    <a class="{{ $navClass(['refuges']) }}" href="{{ route('dashboard.refuges.index') }}"><span class="ar-nav-icon">⌂</span><span>{{ __('stays.dashboard.nav') }}</span></a>
                @endif
                <span class="ar-nav-disabled"><span class="ar-nav-icon">▤</span><span>{{ __('dashboard.nav.guides') }}</span><em>{{ __('dashboard.nav.soon') }}</em></span>
                <span class="ar-nav-disabled"><span class="ar-nav-icon">✦</span><span>{{ __('dashboard.nav.actions') }}</span><em>{{ __('dashboard.nav.soon') }}</em></span>

                <div class="ar-nav-label">{{ __('community.dashboard.nav_label') }}</div>
                <a class="{{ $navClass(['hikes']) }}" href="{{ route('dashboard.hikes.index') }}"><span class="ar-nav-icon">🥾</span><span>{{ __('community.dashboard.hikes_title') }}</span></a>
                <a class="{{ $navClass(['saved']) }}" href="{{ route('dashboard.saved') }}"><span class="ar-nav-icon">♡</span><span>{{ __('community.dashboard.saved_title') }}</span></a>

                <div class="ar-nav-label">{{ __('dashboard.nav.account') }}</div>
                <a class="{{ $navClass(['profile']) }}" href="{{ route('dashboard.profile.edit') }}"><span class="ar-nav-icon">◉</span><span>{{ __('dashboard.nav.profile') }}</span></a>
                <a href="{{ lroute('passport', $user) }}" target="_blank" rel="noopener"><span class="ar-nav-icon">★</span><span>{{ __('dashboard.nav.passport') }}</span></a>
                <form method="post" action="{{ route('logout') }}" class="ar-logout-form">
                    @csrf
                    <button type="submit" class="ar-logout-link"><span class="ar-nav-icon">↳</span><span>{{ __('dashboard.nav.logout') }}</span></button>
                </form>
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
