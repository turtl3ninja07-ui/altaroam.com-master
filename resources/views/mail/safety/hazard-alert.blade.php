@php
    $locale = app()->getLocale();
    $date = fn ($value) => $value?->copy()->locale($locale)->isoFormat('D MMMM YYYY, HH:mm');
@endphp
<x-mail::altaroam :unsubscribe="$unsubscribeUrl">
@include('mail.activity._greeting')

{{ trans_choice('safety.mail.intro', $routes->count()) }}

<x-mail::panel>
**{{ $alert->icon() }} {{ __("safety.types.{$alert->type}") }} · {{ __("safety.severities.{$alert->severity}") }}**<br>
**{{ $alert->tr('title') }}**
@if (filled($alert->tr('body')))
<br>{{ \Illuminate\Support\Str::limit(strip_tags((string) $alert->tr('body')), 600) }}
@endif
@if ($alert->valid_from || $alert->valid_until)
<br><br>{{ $alert->valid_from && $alert->valid_until
    ? __('safety.valid_between', ['from' => $date($alert->valid_from), 'until' => $date($alert->valid_until)])
    : ($alert->valid_until ? __('safety.valid_until', ['until' => $date($alert->valid_until)]) : __('safety.valid_from', ['from' => $date($alert->valid_from)])) }}
@endif
</x-mail::panel>

@foreach ($routes as $route)
- [{{ $route->tr('title') }}]({{ lroute('routes.show', $route) }})
@endforeach

{{ __('safety.mail.advice') }}

@if ($routes->count() === 1)
<x-mail::button :url="lroute('routes.show', $routes->first())">
{{ __('safety.mail.view') }}
</x-mail::button>
@endif

{{ __('safety.mail.reason') }}

@include('mail.activity._signoff')
</x-mail::altaroam>
