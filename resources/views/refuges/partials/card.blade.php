@php
    $mountain = $refuge->tr('mountain');
    $regionLabel = $refuge->tr('region_name');
    $notes = $refuge->tr('notes');
    // Open / closed from the free-text notes (same rules as the detail page)
    $state = match (true) {
        blank($notes) => null,
        (bool) preg_match('/δεν\s+λειτουργ|κλειστ|closed|not\s+(yet\s+)?(open|operat)/iu', $notes) => 'closed',
        (bool) preg_match('/σε\s+λειτουργ|λειτουργεί|open|operat/iu', $notes) => 'open',
        default => null,
    };
    $bar = $refuge->elevation_m ? min(100, round($refuge->elevation_m / 3000 * 100)) : 0;
@endphp
<div class="alt-rf-card">
    <div class="alt-rf-card-top">
        <div class="alt-rf-card-head">
            <h3><a class="alt-card-link" href="{{ lroute('refuges.show', $refuge) }}">{{ $refuge->tr('title') }}</a></h3>
            <span class="alt-rf-card-meta">
                @if (filled($mountain))△ {{ $mountain }}@endif
                @if (filled($mountain) && filled($regionLabel)) · @endif
                {{ $regionLabel }}
            </span>
        </div>
        <span class="alt-rf-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 20h18M5 20V11l7-6 7 6v9M10 20v-5h4v5"/></svg>
        </span>
    </div>

    @if ($state)
        <span class="alt-rf-state is-{{ $state }}">{{ __('refuges.state_'.$state) }}</span>
    @endif

    <div class="alt-rf-card-foot">
        <div class="alt-rf-card-nums">
            <span class="alt-rf-alt">{{ filled($refuge->elevation_raw) ? __('refuges.elevation', ['m' => $refuge->elevation_raw]) : '—' }}</span>
            <span class="alt-rf-beds">{{ filled($refuge->beds_raw) ? __('refuges.beds', ['beds' => $refuge->beds_raw]) : __('refuges.beds_unknown') }}</span>
        </div>
        <span class="alt-rf-bar" aria-hidden="true"><span style="width: {{ $bar }}%"></span></span>
    </div>
</div>
