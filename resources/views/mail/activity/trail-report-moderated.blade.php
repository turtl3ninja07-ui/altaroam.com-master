@php($title = $route ? ($route->tr('title') ?: $route->title) : 'AltaRoam')
<x-mail::altaroam :unsubscribe="$unsubscribeUrl">
@include('mail.activity._greeting')

{!! __("notifications.report.{$decision}", ['title' => e($title)]) !!}

@if (filled($report->comment))
<x-mail::panel>
«{{ \Illuminate\Support\Str::limit($report->comment, 300) }}»<br>
{{ __('notifications.report.sent', ['date' => $report->created_at?->locale(app()->getLocale())->isoFormat('D MMMM YYYY')]) }}
</x-mail::panel>
@endif

@if ($route && $route->status === 'published')
<x-mail::button :url="lroute('routes.show', $route)">
{{ __('notifications.report.view') }}
</x-mail::button>
@endif

@include('mail.activity._signoff')
</x-mail::altaroam>
