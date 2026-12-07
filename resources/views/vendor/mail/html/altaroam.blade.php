{{-- AltaRoam branded activity mail (theme: html/themes/altaroam.css). Usage: <x-mail::altaroam :unsubscribe="$unsubscribeUrl"> --}}
@props(['unsubscribe' => null])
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

{!! $slot !!}

<x-slot:footer>
<x-mail::footer>
{{ __('notifications.footer_reason') }}<br>
@if ($unsubscribe)
[{{ __('notifications.unsubscribe') }}]({{ $unsubscribe }}) · @endif[{{ __('notifications.manage') }}]({{ route('dashboard.profile.edit') }})

© {{ date('Y') }} AltaRoam
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
