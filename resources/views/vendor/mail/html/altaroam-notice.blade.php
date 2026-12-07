{{-- AltaRoam branded transactional mail (stay requests, event sign-ups, partner inquiries). Usage: <x-mail::altaroam-notice> --}}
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
{{ __('notices.footer') }}

© {{ date('Y') }} AltaRoam · {{ parse_url(url('/'), PHP_URL_HOST) }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
