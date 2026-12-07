{{-- Upcoming events on a route (App\View\Components\Events\Upcoming) --}}
<section id="events" class="ar-v3-section ar-route-events" aria-labelledby="route-events-title">
    <div class="ar-local-partners-head">
        <h2 id="route-events-title">{{ __('events.on_route') }}</h2>
        <a href="{{ lroute('events.index') }}">{{ __('events.all') }} →</a>
    </div>
    <ul class="ar-event-mini-list">
        @foreach ($events as $event)
            @php($start = \App\Support\Events\EventPresenter::local($event->starts_at))
            <li>
                <a href="{{ lroute('events.show', $event) }}">
                    <span class="ar-event-date"><strong>{{ $start->format('d') }}</strong>{{ $start->isoFormat('MMM') }}</span>
                    <span>
                        <em class="ar-event-type is-{{ $event->type }}">{{ __('events.types.'.$event->type) }}</em>
                        <strong>{{ $event->tr('title') }}</strong>
                        <small>{{ $start->isoFormat('dddd, HH:mm') }}@if ($event->organization) · {{ $event->organization->tr('title') }}@endif</small>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
