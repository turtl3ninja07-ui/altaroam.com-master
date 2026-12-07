@use('App\Support\Events\EventPresenter')
<x-dashboard.hub :title="__('events.dashboard.title')" section="events" :user="$user">
    <div class="ar-section-head">
        <div>
            <span class="ar-kicker">EcoSystem</span>
            <h1>{{ __('events.dashboard.title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('events.dashboard.subtitle') }}</p>
        </div>
        <a class="ar-hero-cta" href="{{ route('dashboard.events.create') }}">+ {{ __('events.dashboard.new') }}</a>
    </div>

    @if ($events->isEmpty())
        <div class="ar-empty">
            <p>{{ __('events.dashboard.empty') }}</p>
            <a class="ar-hero-cta" href="{{ route('dashboard.events.create') }}">+ {{ __('events.dashboard.new') }}</a>
        </div>
    @else
        <div class="ar-route-list">
            @foreach ($events as $event)
                <article class="ar-route-card">
                    <div>
                        <h3>{{ $event->title }}</h3>
                        <div class="ar-route-meta">
                            <span class="ar-status-chip status-{{ $event->status === 'published' ? 'published' : ($event->status === 'cancelled' ? 'rejected' : 'draft') }}">{{ __('events.statuses.'.$event->status) }}</span>
                            <span>{{ __('events.types.'.$event->type) }}</span>
                            <small>{{ EventPresenter::local($event->starts_at)->format('d/m/Y H:i') }}@if ($event->organization) · {{ $event->organization->title }}@endif</small>
                            <small>{{ __('events.dashboard.signed_up', ['count' => (int) $event->confirmed_spots, 'capacity' => $event->capacity ?: '∞']) }}@if ($event->waitlist_count) · {{ trans_choice('events.waitlist_count', $event->waitlist_count, ['count' => $event->waitlist_count]) }}@endif</small>
                        </div>
                    </div>
                    <div class="ar-route-actions">
                        <a href="{{ lroute('events.show', $event) }}" target="_blank" rel="noopener">{{ $event->isPublic() ? __('dashboard.routes.view') : __('events.dashboard.preview') }}</a>
                        <a href="{{ route('dashboard.events.registrations', $event->id) }}">{{ __('events.dashboard.registrations') }}</a>
                        <a class="ar-btn" href="{{ route('dashboard.events.edit', $event->id) }}">{{ __('dashboard.routes.edit') }}</a>
                    </div>
                </article>
            @endforeach
        </div>
        {{ $events->links() }}
    @endif
</x-dashboard.hub>
