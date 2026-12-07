@php($refuge = $stay->refuge)
<x-mail::altaroam-notice>
{{ __('notifications.greeting', ['name' => $stay->name]) }}

{{ __('stays.mail.requester_intro', ['refuge' => $refuge->tr('title')]) }}

<x-mail::panel>
**{{ __('stays.form.arrival') }}:** {{ $stay->arrival_date->format('d/m/Y') }} → {{ $stay->departureDate()->format('d/m/Y') }}<br>
**{{ __('stays.form.nights') }}:** {{ $stay->nights }} · **{{ __('stays.form.people') }}:** {{ $stay->people }}
</x-mail::panel>

**{{ __('stays.disclaimer_title') }}** {{ __('stays.disclaimer') }}

<x-mail::button :url="lroute('refuges.show', $refuge)">
{{ __('stays.mail.requester_cta') }}
</x-mail::button>

{{ __('notifications.signoff') }}<br>
{{ __('notifications.team') }}
</x-mail::altaroam-notice>
