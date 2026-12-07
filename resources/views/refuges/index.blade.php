@php
    $regionName = $region?->tr('name');
@endphp
<x-layouts.site
    :title="$regionName ? strip_tags(str_replace('<br>', ' ', __('refuges.hero_title_region', ['region' => $regionName]))) : __('refuges.title')"
    :description="__('refuges.description')"
    body-class="wp-singular page-template-default page page-id-1753">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="alt-refuges-page">

            <div class="alt-refuges-hero">
                <div class="alt-refuges-hero-content">
                    <span class="alt-kicker">{{ $regionName ?? __('refuges.kicker') }}</span>
                    <h1>{!! $regionName ? __('refuges.hero_title_region', ['region' => e($regionName)]) : __('refuges.hero_title') !!}</h1>
                    <p>{{ __('refuges.hero_text') }}</p>
                </div>
            </div>

            <div class="alt-refuges-wrap">

                <div class="alt-filters">
                    <a @class(['is-active' => $selected === '']) href="{{ lroute('refuges.index') }}">{{ __('refuges.all_regions') }}</a>
                    @foreach ($regions as $r)
                        <a @class(['is-active' => $selected === $r->slug]) href="{{ lroute('refuges.index', ['refuge_region' => $r->slug]) }}">{{ $r->tr('name') }}</a>
                    @endforeach
                </div>

                <div class="alt-verified-wrapper">
                    <div class="alt-verified-badge">
                        <div class="alt-verified-icon">✔</div>
                        <div class="alt-verified-text">
                            <span>{{ __('refuges.verified_label') }}</span>
                            <strong>{{ __('refuges.verified_source') }}</strong>
                        </div>
                    </div>
                </div>

                <div class="alt-toolbar">
                    <p>{!! __('refuges.found', ['count' => (int) $refuges->total()]) !!}</p>
                </div>

                <div class="alt-refuges-grid">
                    @forelse ($refuges as $refuge)
                        @include('refuges.partials.card', ['refuge' => $refuge])
                    @empty
                        <p class="alt-no-results">{{ $selected !== '' ? __('refuges.empty_region') : __('refuges.empty') }}</p>
                    @endforelse
                </div>

                @if ($refuges->lastPage() > 1)
                    <nav class="alt-pagination" aria-label="{{ __('refuges.pagination') }}">
                        @for ($i = 1; $i <= $refuges->lastPage(); $i++)
                            <a @class(['current' => $i === $refuges->currentPage()])
                               @if ($i === $refuges->currentPage()) aria-current="page" @endif
                               href="{{ lroute('refuges.index', array_filter(['refuge_region' => $selected, 'refuge_page' => $i])) }}">{{ $i }}</a>
                        @endfor
                    </nav>
                @endif

                @if ($region)
                    <x-partners.local :for="$region" variant="wide" />
                @endif

            </div>
        </section>
    </div>
</x-layouts.site>
