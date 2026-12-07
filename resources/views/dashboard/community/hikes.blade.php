@use('App\Support\Community\Img')
<x-dashboard.hub :title="__('community.dashboard.hikes_title')" section="hikes" :user="$user">
    <div class="ar-hub-hero">
        <div>
            <span class="ar-kicker">{{ __('community.dashboard.kicker') }}</span>
            <h1>{{ __('community.dashboard.hikes_title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('community.dashboard.hikes_subtitle') }}</p>
        </div>
        <div class="ar-hub-hero-actions">
            <a class="ar-hero-cta" href="{{ lroute('routes.index') }}">{{ __('community.dashboard.find_route') }} →</a>
        </div>
    </div>

    @if ($logs->isEmpty())
        <p class="ar-hub-empty">{{ __('community.dashboard.hikes_empty') }}</p>
    @else
        <ul class="ar-hub-list">
            @foreach ($logs as $log)
                @php
                    $route = $log->route;
                    $thumb = $route ? Img::media($route->thumbnail, 'medium') : null;
                    $state = ! $log->is_public ? 'private' : ($log->moderation_status === 'published' ? 'public' : $log->moderation_status);
                @endphp
                <li class="ar-hub-hike">
                    @if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy">@else<span class="ar-hub-thumb"></span>@endif
                    <div>
                        <h3>
                            @if ($route && $route->status === 'published')
                                <a href="{{ lroute('routes.show', $route) }}#hikes">{{ $route->tr('title') }}</a>
                            @else
                                {{ $route?->tr('title') ?? '—' }}
                            @endif
                        </h3>
                        <div class="ar-hub-hike-meta">
                            <span>🥾 {{ $log->hiked_on->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</span>
                            <span>📷 {{ $log->photos->count() }}</span>
                            <span @class(['ar-hub-badge', "is-{$state}"])>{{ __("community.dashboard.state.{$state}") }}</span>
                        </div>
                    </div>
                    <div class="ar-hub-hike-actions">
                        <a class="ar-btn" href="{{ route('dashboard.hikes.edit', $log) }}">{{ __('community.dashboard.edit') }}</a>
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $logs->links() }}
    @endif
</x-dashboard.hub>
