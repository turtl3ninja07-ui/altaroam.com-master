@php($name = $organization->tr('title') ?: $organization->title)
<x-mail::altaroam :unsubscribe="$unsubscribeUrl">
@include('mail.activity._greeting')

{!! __("notifications.join.{$decision}", ['name' => e($name)]) !!}

@if ($decision === 'approved')
@if ($role)
{{ __('notifications.join.role', ['role' => \App\Support\Community\Ecosystem::roleName($role)]) }}
@endif

<x-mail::button :url="lroute('ecosystem.show', $organization)">
{{ __('notifications.join.view') }}
</x-mail::button>
@endif

@include('mail.activity._signoff')
</x-mail::altaroam>
