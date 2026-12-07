@php($title = $route->tr('title') ?: $route->title)
<x-mail::altaroam :unsubscribe="$unsubscribeUrl">
@include('mail.activity._greeting')

@if ($decision === 'rejected')
{!! __('notifications.route.rejected', ['title' => e($title)]) !!}

@if (filled($reason))
<x-mail::panel>
**{{ __('notifications.route.reason') }}**<br>
{{ $reason }}
</x-mail::panel>
@endif

{{ __('notifications.route.fix') }}

<x-mail::button :url="route('dashboard')">
{{ __('notifications.route.open_hub') }}
</x-mail::button>
@else
{!! __($decision === 'published' ? 'notifications.route.published' : 'notifications.route.approved', ['title' => e($title)]) !!}

<x-mail::button :url="lroute('routes.show', $route)">
{{ __('notifications.route.view') }}
</x-mail::button>
@endif

@include('mail.activity._signoff')
</x-mail::altaroam>
