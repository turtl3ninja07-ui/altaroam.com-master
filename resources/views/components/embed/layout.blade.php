{{-- Minimal frameable layout for /embed/* (no site chrome, no session, no auth popups). --}}
@props(['title', 'theme' => 'dark', 'canonical' => null])
<!doctype html>
<html lang="{{ app()->getLocale() === 'el' ? 'el' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} – AltaRoam</title>
    <meta name="robots" content="noindex, follow">
    @if ($canonical)
        <link rel="canonical" href="{{ $canonical }}">
    @endif
    <link rel="icon" href="{{ asset(config('altaroam.favicon')) }}" sizes="32x32">
    @fonts
    @vite(['resources/css/embed.css', 'resources/js/embed.js'])
</head>
<body class="ar-embed ar-embed--{{ $theme }}">
    {{ $slot }}
</body>
</html>
