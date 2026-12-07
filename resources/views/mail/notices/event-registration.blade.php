@php
    $event = $registration->event;
    $when = \App\Support\Events\EventPresenter::when($event);
    $place = \App\Support\Events\EventPresenter::location($event);
@endphp
<x-mail::altaroam-notice>
{{ __('notifications.greeting', ['name' => $registration->name]) }}

{!! __("events.mail.{$kind}", ['title' => '**'.e($event->tr('title')).'**', 'when' => e($when)]) !!}

<x-mail::panel>
📅 {{ $when }}<br>
@if ($place)
📍 {{ $place }}<br>
@endif
{{ __('events.signup.spots') }}: {{ $registration->spots }}
</x-mail::panel>

@if (in_array($kind, ['confirmed', 'promoted', 'reminder'], true))
{{ __('events.mail.calendar_hint') }} [{{ __('events.add_ics') }}]({{ route('events.ics', $event) }})

@endif
<x-mail::button :url="lroute('events.show', $event)">
{{ __('events.mail.view') }}
</x-mail::button>

@if (! in_array($kind, ['cancelled', 'event_cancelled'], true))
{{ __('events.mail.manage_hint') }} [{{ __('events.signup.manage') }}]({{ lroute('events.registration', $registration) }})
@endif

{{ __('notifications.signoff') }}<br>
{{ $event->organization?->tr('title') ?: __('notifications.team') }}
</x-mail::altaroam-notice>
