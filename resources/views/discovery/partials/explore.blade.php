{{-- Links between the discovery tools (regions, collections, nearby, trip planner); the current one is left out --}}
@php
    $current = preg_replace('/^en\./', '', (string) request()->route()?->getName());
    $tools = collect([
        'regions.index' => ['⛰', 'discovery.regions', 'discovery.regions_text'],
        'collections.index' => ['✦', 'discovery.collections', 'discovery.collections_text'],
        'nearby' => ['◎', 'discovery.nearby', 'discovery.nearby_text'],
        'trips.plan' => ['⇢', 'discovery.planner', 'discovery.planner_text'],
    ])->except($current);
@endphp
<nav class="ar-disc-explore" aria-label="{{ __('discovery.explore') }}">
    <h2>{{ __('discovery.explore') }}</h2>
    <div class="ar-disc-explore-grid">
        @foreach ($tools as $name => [$icon, $label, $text])
            <a href="{{ lroute($name) }}">
                <span aria-hidden="true">{{ $icon }}</span>
                <strong>{{ __($label) }}</strong>
                <small>{{ __($text) }}</small>
            </a>
        @endforeach
    </div>
</nav>
