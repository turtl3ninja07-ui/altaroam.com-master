<x-dashboard.hub :title="__('stays.dashboard.title')" section="refuges" :user="$user">
    <div class="ar-section-head">
        <div>
            <span class="ar-kicker">{{ __('stays.dashboard.kicker') }}</span>
            <h1>{{ __('stays.dashboard.title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('stays.dashboard.subtitle') }}</p>
        </div>
    </div>

    @if ($refuges->isEmpty())
        <div class="ar-empty"><p>{{ __('stays.dashboard.empty') }}</p></div>
    @else
        <div class="ar-route-list">
            @foreach ($refuges as $refuge)
                <article class="ar-route-card">
                    <div>
                        <h3>{{ $refuge->tr('title') }}</h3>
                        <div class="ar-route-meta">
                            @if ($refuge->new_requests_count)
                                <span class="ar-status-chip status-pending">{{ trans_choice('stays.dashboard.new_count', $refuge->new_requests_count, ['count' => $refuge->new_requests_count]) }}</span>
                            @endif
                            @unless ($refuge->accepts_requests)
                                <span class="ar-status-chip status-draft">{{ __('stays.dashboard.requests_off') }}</span>
                            @endunless
                            <small>{{ $refuge->tr('mountain') }}</small>
                        </div>
                    </div>
                    <div class="ar-route-actions">
                        @if ($refuge->status === 'published')
                            <a href="{{ lroute('refuges.show', $refuge) }}" target="_blank" rel="noopener">{{ __('dashboard.routes.view') }}</a>
                        @endif
                        <a class="ar-btn" href="{{ route('dashboard.refuges.show', $refuge->id) }}">{{ __('stays.dashboard.manage') }}</a>
                    </div>
                </article>
            @endforeach
        </div>
        {{ $refuges->links() }}
    @endif
</x-dashboard.hub>
