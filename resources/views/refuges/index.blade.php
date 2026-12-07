@php
    use App\Http\Controllers\RefugeController;

    $regionName = $region?->tr('name');
    $total = $counts->sum();
    $url = fn (string $regionSlug, string $sortKey, array $extra = []) => lroute('refuges.index', RefugeController::filters($regionSlug, $sortKey, $extra));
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

                <nav class="alt-rf-chips" aria-label="{{ __('refuges.region') }}">
                    <a @class(['is-active' => $selected === '']) href="{{ $url('', $sort) }}" @if ($selected === '') aria-current="true" @endif>
                        {{ __('refuges.all_regions') }} <span class="alt-rf-count">{{ $total }}</span>
                    </a>
                    @foreach ($regions as $r)
                        <a @class(['is-active' => $selected === $r->slug]) href="{{ $url($r->slug, $sort) }}" @if ($selected === $r->slug) aria-current="true" @endif>
                            {{ $r->tr('name') }} <span class="alt-rf-count">{{ $counts[$r->id] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="alt-rf-toolbar">
                    <p>{!! __('refuges.found', ['count' => (int) $refuges->total()]) !!}</p>
                    <nav class="alt-rf-seg" aria-label="{{ __('refuges.sort_label') }}">
                        @foreach (RefugeController::SORTS as $key)
                            <a href="{{ $url($selected, $key) }}" @if ($sort === $key) aria-current="true" @endif>{{ __('refuges.sort_'.$key) }}</a>
                        @endforeach
                    </nav>
                </div>

                <div class="alt-rf-layout">
                    <div class="alt-rf-grid">
                        @forelse ($refuges as $refuge)
                            @include('refuges.partials.card', ['refuge' => $refuge])
                        @empty
                            <p class="alt-no-results">{{ $selected !== '' ? __('refuges.empty_region') : __('refuges.empty') }}</p>
                        @endforelse
                    </div>

                    <aside class="alt-rf-side">
                        <div class="alt-rf-panel">
                            <div class="alt-verified-badge">
                                <div class="alt-verified-icon">✔</div>
                                <div class="alt-verified-text">
                                    <span>{{ __('refuges.verified_label') }}</span>
                                    <strong>{{ __('refuges.verified_source') }}</strong>
                                </div>
                            </div>
                        </div>

                        @if ($highest->count() > 1)
                            <div class="alt-rf-panel">
                                <h2 class="alt-rf-panel-title">{{ $regionName ? __('refuges.highest_in', ['region' => $regionName]) : __('refuges.highest') }}</h2>
                                <ol class="alt-rf-ladder">
                                    @foreach ($highest as $h)
                                        <li>
                                            <a href="{{ lroute('refuges.show', $h) }}">
                                                <span class="n" title="{{ $h->tr('title') }}">{{ preg_replace('/^(Καταφύγιο|Refuge)\s+/u', '', $h->tr('title')) }}</span>
                                                <span class="b" aria-hidden="true"><span style="width: {{ max(4, min(100, round(($h->elevation_m - 600) / 2300 * 100))) }}%"></span></span>
                                                <span class="a">{{ __('refuges.elevation', ['m' => $h->elevation_m]) }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @endif

                        <div class="alt-rf-cta">
                            <strong>{{ __('refuges.suggest_title') }}</strong>
                            <p>{{ __('refuges.suggest_text') }}</p>
                            <a href="{{ lroute('contact') }}">{{ __('refuges.suggest_cta') }}</a>
                        </div>
                    </aside>
                </div>

                @if ($refuges->lastPage() > 1)
                    <nav class="alt-pagination" aria-label="{{ __('refuges.pagination') }}">
                        @for ($i = 1; $i <= $refuges->lastPage(); $i++)
                            <a @class(['current' => $i === $refuges->currentPage()])
                               @if ($i === $refuges->currentPage()) aria-current="page" @endif
                               href="{{ $url($selected, $sort, ['refuge_page' => $i > 1 ? $i : null]) }}">{{ $i }}</a>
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
