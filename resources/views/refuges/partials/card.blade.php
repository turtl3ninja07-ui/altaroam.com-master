@php
    $mountain = $refuge->tr('mountain');
    $location = $refuge->tr('location');
@endphp
<div class="alt-card">
    @if (filled($mountain))
        <div class="alt-mountain">△ {{ $mountain }}</div>
    @endif

    <h3><a class="alt-card-link" href="{{ lroute('refuges.show', $refuge) }}">{{ $refuge->tr('title') }}</a></h3>

    <div class="alt-meta">
        @if (filled($location))
            <div>📍 {{ $location }}</div>
        @endif
        @if (filled($refuge->elevation_raw))
            <div>⛰ {{ __('refuges.elevation', ['m' => $refuge->elevation_raw]) }}</div>
        @endif
        @if (filled($refuge->beds_raw))
            <div>🛏 {{ __('refuges.beds', ['beds' => $refuge->beds_raw]) }}</div>
        @endif
        @if (filled($refuge->contact_info))
            <div>☎ {{ $refuge->tr('contact_info') }}</div>
        @endif
    </div>
</div>
