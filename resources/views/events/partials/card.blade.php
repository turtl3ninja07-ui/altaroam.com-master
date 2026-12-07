{{-- Event card for the /events list. $event (with confirmed_spots from withSum) --}}
@php
    $start = \App\Support\Events\EventPresenter::local($event->starts_at);
    $image = \App\Support\Community\Img::media($event->thumbnail, 'medium');
    $left = $event->capacity ? max(0, $event->capacity - (int) ($event->confirmed_spots ?? 0)) : null;
@endphp
<article @class(['ar-event-card', 'is-cancelled' => $event->status === 'cancelled'])>
    <a class="ar-event-card-link" href="{{ lroute('events.show', $event) }}">
        <span class="ar-event-date"><strong>{{ $start->format('d') }}</strong>{{ $start->isoFormat('MMM') }}</span>
        @if ($image)
            <img src="{{ $image }}" alt="" loading="lazy" decoding="async" class="ar-event-thumb">
        @endif
        <span class="ar-event-body">
            <span class="ar-event-meta">
                <em class="ar-event-type is-{{ $event->type }}">{{ __('events.types.'.$event->type) }}</em>
                @if ($event->status === 'cancelled')
                    <em class="ar-event-badge is-cancelled">{{ __('events.cancelled') }}</em>
                @elseif ($left === 0)
                    <em class="ar-event-badge is-full">{{ __('events.full_waitlist') }}</em>
                @elseif ($left !== null)
                    <em class="ar-event-badge">{{ trans_choice('events.spots_left', $left, ['count' => $left]) }}</em>
                @endif
            </span>
            <strong class="ar-event-title">{{ $event->tr('title') }}</strong>
            <small>
                {{ $start->isoFormat('dddd, HH:mm') }}
                @if ($event->region) · {{ $event->region->tr('name') }}@endif
                @if ($event->organization) · {{ $event->organization->tr('title') }}@endif
            </small>
            @if (filled($event->tr('excerpt')))
                <span class="ar-event-excerpt">{{ \Illuminate\Support\Str::limit(strip_tags($event->tr('excerpt')), 160) }}</span>
            @endif
        </span>
    </a>
</article>
