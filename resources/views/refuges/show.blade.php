@php
    $title = $refuge->tr('title');
    $mountain = $refuge->tr('mountain');
    $location = $refuge->tr('location');
    $notes = $refuge->tr('notes');
    $contact = $refuge->tr('contact_info');
    $region = $refuge->region;
    $regionName = $region?->tr('name') ?? $refuge->tr('region_name');
    $regionUrl = $region ? lroute('refuges.index', ['refuge_region' => $region->slug]) : null;

    // Status pill colour from the free-text notes ("Σε λειτουργία", "ΔΕΝ ΛΕΙΤΟΥΡΓΕΙ", …)
    $statusClass = match (true) {
        blank($notes) => null,
        (bool) preg_match('/δεν\s+λειτουργ|κλειστ|closed|not\s+(yet\s+)?(open|operat)/iu', $notes) => 'is-closed',
        (bool) preg_match('/σε\s+λειτουργ|λειτουργεί|open|operat/iu', $notes) => 'is-open',
        default => 'is-info',
    };

    // Escape, then turn phone numbers into tel: links
    $linkPhones = fn (string $text) => preg_replace_callback(
        '/\+?\d[\d\- ]{6,}\d/u',
        fn ($m) => '<a href="tel:'.preg_replace('/[^\d+]/', '', $m[0]).'">'.$m[0].'</a>',
        e($text),
    );

    $description = $refuge->tr('seo_description') ?: __('refuges.detail_description', [
        'title' => $title,
        'mountain' => $mountain ?: '—',
        'region' => $regionName ?: '—',
    ]);
@endphp
<x-layouts.site
    :title="$refuge->tr('seo_title') ?: $title"
    :description="$description"
    body-class="wp-singular refuges-template-default single single-refuges postid-{{ $refuge->id }}">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="alt-refuges-page alt-refuge-detail">

            <div class="alt-refuges-hero alt-refuge-hero">
                <div class="alt-refuges-hero-content">
                    <a class="alt-refuge-back" href="{{ lroute('refuges.index') }}">← {{ __('refuges.back') }}</a>

                    <span class="alt-kicker">
                        @if (filled($mountain))△ {{ $mountain }}@else{{ __('refuges.kicker') }}@endif
                    </span>

                    <h1>{{ $title }}</h1>

                    <div class="alt-refuge-hero-tags">
                        @if ($regionName)
                            @if ($regionUrl)
                                <a class="alt-refuge-tag" href="{{ $regionUrl }}">{{ $regionName }}</a>
                            @else
                                <span class="alt-refuge-tag">{{ $regionName }}</span>
                            @endif
                        @endif
                        @if (filled($refuge->elevation_raw))
                            <span class="alt-refuge-tag">⛰ {{ __('refuges.elevation', ['m' => $refuge->elevation_raw]) }}</span>
                        @endif
                        @if (in_array($statusClass, ['is-open', 'is-closed'], true))
                            <span class="alt-refuge-status {{ $statusClass }}">{{ $notes }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="alt-refuges-wrap">
                {{-- Active closures / hazard alerts around the refuge (resources/views/safety/alerts/banner) --}}
                @include('safety.alerts.banner', ['hazardAlerts' => app(\App\Support\Safety\Hazards::class)->forRefuge($refuge)])

                <div class="alt-refuge-layout">

                    <div class="alt-refuge-main">
                        <h2 class="alt-refuge-heading">{{ __('refuges.facts') }}</h2>

                        <div class="alt-refuge-facts">
                            @if (filled($mountain))
                                <div class="alt-refuge-fact">
                                    <span>{{ __('refuges.mountain') }}</span>
                                    <strong>△ {{ $mountain }}</strong>
                                </div>
                            @endif
                            @if ($regionName)
                                <div class="alt-refuge-fact">
                                    <span>{{ __('refuges.region') }}</span>
                                    <strong>
                                        @if ($regionUrl)
                                            <a href="{{ $regionUrl }}">{{ $regionName }} →</a>
                                        @else
                                            {{ $regionName }}
                                        @endif
                                    </strong>
                                </div>
                            @endif
                            @if (filled($location))
                                <div class="alt-refuge-fact">
                                    <span>{{ __('refuges.location') }}</span>
                                    <strong>📍 {{ $location }}</strong>
                                </div>
                            @endif
                            @if (filled($refuge->elevation_raw))
                                <div class="alt-refuge-fact">
                                    <span>{{ __('refuges.altitude') }}</span>
                                    <strong>⛰ {{ __('refuges.elevation', ['m' => $refuge->elevation_raw]) }}</strong>
                                </div>
                            @endif
                            @if (filled($refuge->beds_raw))
                                <div class="alt-refuge-fact">
                                    <span>{{ __('refuges.capacity') }}</span>
                                    <strong>🛏 {{ __('refuges.beds', ['beds' => $refuge->beds_raw]) }}</strong>
                                </div>
                            @endif
                            @if (filled($notes))
                                <div class="alt-refuge-fact {{ $statusClass }}">
                                    <span>{{ __('refuges.status') }}</span>
                                    <strong>{!! $linkPhones($notes) !!}</strong>
                                </div>
                            @endif
                        </div>

                        @if (filled($contact))
                            <div class="alt-refuge-panel alt-refuge-contact">
                                <h2 class="alt-refuge-heading">{{ __('refuges.contact') }}</h2>
                                <div class="alt-refuge-contact-row">
                                    <span class="alt-refuge-contact-icon" aria-hidden="true">☎</span>
                                    <div>
                                        <span class="alt-refuge-label">{{ __('refuges.phone') }}</span>
                                        <p>{!! $linkPhones($contact) !!}</p>
                                    </div>
                                </div>
                                <p class="alt-refuge-note">{{ __('refuges.contact_note') }}</p>
                            </div>
                        @endif

                        @if (filled($refuge->tr('body')))
                            <div class="alt-refuge-panel alt-refuge-body">{!! $refuge->tr('body') !!}</div>
                        @endif

                        {{-- Availability calendar + "Request a stay" form, local partners (components/refuges, components/partners) --}}
                        <x-refuges.stay-panel :refuge="$refuge" />
                        <x-partners.local :for="$refuge" />

                        <div class="alt-verified-wrapper">
                            <div class="alt-verified-badge">
                                <div class="alt-verified-icon">✔</div>
                                <div class="alt-verified-text">
                                    <span>{{ __('refuges.verified_label') }}</span>
                                    <strong>{{ __('refuges.verified_source') }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Map position + live weather for the refuge (refuges/partials/location, refuges/partials/conditions) --}}
                    @includeIf('refuges.partials.location')
                    @includeIf('refuges.partials.conditions')

                    @if ($region)
                        <aside class="alt-refuge-sidebar">
                            <div class="alt-refuge-panel">
                                <h2 class="alt-refuge-heading">{{ __('refuges.other_in_region') }}</h2>

                                @forelse ($others as $other)
                                    <a class="alt-refuge-other" href="{{ lroute('refuges.show', $other) }}">
                                        @if (filled($other->tr('mountain')))
                                            <span class="alt-refuge-other-mountain">△ {{ $other->tr('mountain') }}</span>
                                        @endif
                                        <strong>{{ $other->tr('title') }}</strong>
                                        @if (filled($other->elevation_raw))
                                            <span class="alt-refuge-other-meta">⛰ {{ __('refuges.elevation', ['m' => $other->elevation_raw]) }}</span>
                                        @endif
                                    </a>
                                @empty
                                    <p class="alt-refuge-note">{{ __('refuges.other_empty') }}</p>
                                @endforelse

                                @if ($regionCount > 1)
                                    <a class="alt-refuge-more" href="{{ $regionUrl }}">{{ __('refuges.all_in_region', ['region' => $regionName]) }} ({{ $regionCount }}) →</a>
                                @endif
                            </div>
                        </aside>
                    @endif

                </div>

                <a class="alt-refuge-back alt-refuge-back-bottom" href="{{ lroute('refuges.index') }}">← {{ __('refuges.back') }}</a>
            </div>
        </section>
    </div>
</x-layouts.site>
