@php
    $c = $digest['counts'];
    $since = \Illuminate\Support\Carbon::parse($digest['since'])->locale(app()->getLocale())->isoFormat('D MMMM YYYY');
    $row = fn (string $key) => '['.__("notifications.digest.{$key}").']('.$digest['links'][$key].')';
@endphp
<x-mail::altaroam :unsubscribe="$unsubscribeUrl">
@include('mail.activity._greeting')

{{ __('notifications.digest.intro') }}

<x-mail::table>
| {{ __('notifications.digest.item') }} | {{ __('notifications.digest.count') }} |
|:--|--:|
@foreach (['routes', 'trail_reports', 'water_reports', 'water_points', 'join_requests', 'messages', 'users'] as $key)
@if ($c[$key] > 0)
| {!! $row($key) !!} | **{{ $c[$key] }}** |
@endif
@endforeach
</x-mail::table>

@if ($digest['routes'])
**{{ __('notifications.digest.routes') }}**

@foreach ($digest['routes'] as $r)
- [{{ $r['title'] }}]({{ $r['url'] }})@if ($r['author']) — {{ __('notifications.digest.by', ['name' => $r['author']]) }}@endif

@endforeach
@if ($c['routes'] > count($digest['routes']))
- {{ __('notifications.digest.more', ['count' => $c['routes'] - count($digest['routes'])]) }}
@endif

@endif
@if ($digest['joins'])
**{{ __('notifications.digest.join_requests') }}**

@foreach ($digest['joins'] as $j)
- [{{ $j['organization'] }}]({{ $j['url'] }}) — {{ $j['user'] }}
@endforeach

@endif
@if ($digest['messages'])
**{{ __('notifications.digest.messages') }}**

@foreach ($digest['messages'] as $m)
- [{{ $m['subject'] }}]({{ $m['url'] }}) — {{ $m['from'] }}
@endforeach

@endif
@if ($digest['users'])
**{{ __('notifications.digest.users') }}**

@foreach ($digest['users'] as $u)
- [{{ $u['name'] }}]({{ $u['url'] }})
@endforeach

@endif
<x-mail::button :url="$digest['links']['admin']">
{{ __('notifications.digest.open_admin') }}
</x-mail::button>

<small>{{ __('notifications.digest.since', ['date' => $since]) }}</small>

@include('mail.activity._signoff')
</x-mail::altaroam>
