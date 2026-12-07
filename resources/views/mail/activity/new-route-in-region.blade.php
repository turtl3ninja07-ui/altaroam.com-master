@php
    $title = $route->tr('title') ?: $route->title;
    $regionName = $region->tr('name');
    $excerpt = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($route->tr('excerpt') ?: $route->tr('overview'))))), 240);
@endphp
<x-mail::layout>
<x-slot:header>
<tr>
<td class="header">
<a href="{{ url('/') }}" style="display: inline-block;">
<img src="{{ asset('images/site/logo.png') }}" class="logo" width="200" alt="AltaRoam">
</a>
</td>
</tr>
</x-slot:header>

@include('mail.activity._greeting')

{!! __('community.mail.intro', ['region' => e($regionName), 'title' => e($title)]) !!}

@if ($excerpt !== '')
<x-mail::panel>
{{ $excerpt }}
</x-mail::panel>
@endif

<x-mail::button :url="lroute('routes.show', $route)">
{{ __('community.mail.view') }}
</x-mail::button>

@include('mail.activity._signoff')

<x-slot:footer>
<x-mail::footer>
{{ __('community.mail.footer_reason', ['region' => $regionName]) }}<br>
@if ($unsubscribeUrl)
[{{ __('community.mail.unfollow', ['region' => $regionName]) }}]({{ $unsubscribeUrl }}) · @endif[{{ __('community.mail.manage') }}]({{ route('dashboard.saved') }})

© {{ date('Y') }} AltaRoam
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
