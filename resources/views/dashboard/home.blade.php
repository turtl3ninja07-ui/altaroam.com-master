<x-dashboard.hub :title="__('dashboard.home.title')" section="home" :user="$user">
    <div class="ar-hub-hero">
        <div>
            <span class="ar-kicker">Contributor Hub</span>
            <h1>{{ __("dashboard.home.greeting.{$greeting}") }}, {{ $user->display_name }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('dashboard.home.subtitle') }}</p>
        </div>
        <div class="ar-hub-hero-actions">
            <form method="get" action="{{ route('dashboard.routes.index') }}" class="ar-hub-search" role="search">
                <input type="search" name="search" placeholder="{{ __('dashboard.home.search') }}" aria-label="{{ __('dashboard.home.search') }}">
            </form>
            @if ($counts['pending'] > 0)
                <a class="ar-hub-bell" href="{{ route('dashboard.routes.index', ['status' => 'pending']) }}" title="{{ __('dashboard.home.pending_bubble', ['count' => $counts['pending']]) }}">●<em>{{ $counts['pending'] }}</em></a>
            @endif
            <a class="ar-hero-cta" href="{{ route('dashboard.routes.create') }}">+ {{ __('dashboard.nav.new_route') }}</a>
        </div>
    </div>

    <div class="ar-stat-grid">
        @foreach (['published', 'pending', 'draft', 'total'] as $key)
            <a class="ar-stat-tile ar-stat-{{ $key }}" href="{{ route('dashboard.routes.index', $key === 'total' ? [] : ['status' => $key]) }}">
                <span>{{ __("dashboard.status.{$key}") }}</span>
                <strong>{{ $counts[$key] }}</strong>
            </a>
        @endforeach
    </div>

    <div class="ar-hub-grid">
        <div class="ar-hub-card ar-level-card">
            <span class="ar-kicker">{{ __('dashboard.home.level_kicker') }}</span>
            <h2>{{ __("dashboard.levels.{$level['key']}") }}</h2>
            <div class="ar-progress" role="progressbar" aria-valuenow="{{ $level['progress'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $level['progress'] }}%"></span></div>
            <p>{{ trans_choice('dashboard.home.level_remaining', $level['remaining'], ['count' => $level['remaining']]) }}</p>
            <ul class="ar-level-steps">
                @foreach (array_reverse(\App\Http\Controllers\Dashboard\DashboardController::LEVELS) as [$min, $key])
                    <li @class(['is-active' => $key === $level['key'], 'is-done' => $counts['published'] >= $min])><strong>{{ __("dashboard.levels.{$key}") }}</strong><small>{{ $min }}+</small></li>
                @endforeach
            </ul>
        </div>

        @if ($latestDraft)
            <div class="ar-hub-card ar-continue-card">
                <span class="ar-kicker">{{ __('dashboard.home.continue') }}</span>
                <h2>{{ $latestDraft->title }}</h2>
                <p>{{ __('dashboard.home.last_saved', ['date' => $latestDraft->updated_at->format('d/m/Y H:i')]) }}</p>
                <a class="ar-btn" href="{{ route('dashboard.routes.edit', $latestDraft->id) }}">{{ __('dashboard.home.continue_cta') }} →</a>
            </div>
        @endif
    </div>

    <div class="ar-dashboard-cards">
        <a href="{{ route('dashboard.routes.create') }}"><strong>＋ {{ __('dashboard.nav.new_route') }}</strong><span>{{ __('dashboard.home.card_new') }}</span></a>
        <a href="{{ route('dashboard.routes.index') }}"><strong>⌖ {{ __('dashboard.routes.title') }}</strong><span>{{ __('dashboard.home.card_routes') }}</span></a>
        <a href="{{ route('dashboard.profile.edit') }}"><strong>◉ {{ __('dashboard.profile.title') }}</strong><span>{{ __('dashboard.home.card_profile') }}</span></a>
    </div>

    <div class="ar-hub-card ar-roadmap">
        <span class="ar-kicker">{{ __('dashboard.home.coming_next') }}</span>
        <ul>
            <li><strong>Guides CMS</strong><span>{{ __('dashboard.home.roadmap_guides') }}</span></li>
            <li><strong>Actions CMS</strong><span>{{ __('dashboard.home.roadmap_actions') }}</span></li>
            <li><strong>EcoSystem CMS</strong><span>{{ __('dashboard.home.roadmap_ecosystem') }}</span></li>
        </ul>
    </div>
</x-dashboard.hub>
