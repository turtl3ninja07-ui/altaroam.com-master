@php($refuge = $stay->refuge)
<x-mail::altaroam-notice>
{{ __('stays.mail.manager_intro', ['refuge' => $refuge->tr('title')]) }}

<x-mail::panel>
**{{ __('stays.form.arrival') }}:** {{ $stay->arrival_date->format('d/m/Y') }} → {{ $stay->departureDate()->format('d/m/Y') }}<br>
**{{ __('stays.form.nights') }}:** {{ $stay->nights }} · **{{ __('stays.form.people') }}:** {{ $stay->people }}<br>
**{{ __('stays.form.name') }}:** {{ $stay->name }}<br>
**{{ __('stays.form.email') }}:** {{ $stay->email }}<br>
@if ($stay->phone)
**{{ __('stays.form.phone') }}:** {{ $stay->phone }}<br>
@endif
</x-mail::panel>

@if ($stay->message)
**{{ __('stays.form.message') }}:**

{{ $stay->message }}
@endif

{{ __('stays.mail.manager_reply') }}

<x-mail::button :url="route('dashboard.refuges.show', $refuge->id)">
{{ __('stays.mail.manager_cta') }}
</x-mail::button>

{{ __('stays.mail.manager_note') }}
</x-mail::altaroam-notice>
