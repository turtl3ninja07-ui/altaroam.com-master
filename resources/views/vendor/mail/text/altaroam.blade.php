@props(['unsubscribe' => null])
AltaRoam — {{ url('/') }}

{{ $slot }}

--
{{ __('notifications.footer_reason') }}
@if ($unsubscribe)
{{ __('notifications.unsubscribe') }}: {{ $unsubscribe }}
@endif
{{ __('notifications.manage') }}: {{ route('dashboard.profile.edit') }}
