@php
    $indexUrl = lroute('routes.index');
@endphp
<x-layouts.site
    :title="__('routes.title')"
    :description="__('routes.description')"
    body-class="wp-singular page-template-default page page-id-1765">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="alt-routes-hero">
            <span>{{ __('routes.kicker') }}</span>
            <h1>{{ __('routes.hero_title') }}</h1>
            <p>{{ __('routes.hero_text') }}</p>
        </section>

        <div class="alt-routes-cinematic-left">
            <div class="alt-quick-box">
                <span>{{ __('routes.quick_links') }}</span>
                <a href="{{ $indexUrl }}">{{ __('routes.quick_featured') }}</a>
                <a href="{{ $indexUrl }}">{{ __('routes.quick_new') }}</a>
                <a href="{{ $indexUrl }}">{{ __('routes.quick_regions') }}</a>
            </div>
            <div class="alt-manifesto">
                {{ __('routes.manifesto') }}<br>
                <strong>AltaRoam.</strong>
            </div>
        </div>

        <div class="alt-routes-cinematic-right alt-lnt-panel">
            <div class="alt-lnt-mountain-svg">
                <svg viewBox="0 0 320 90" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M18 70 L70 42 L112 56 L165 12 L218 58 L262 38 L302 70" />
                    <path d="M70 42 L92 67" />
                    <path d="M165 12 L148 52" />
                    <path d="M165 12 L185 58" />
                    <path d="M42 73 C78 62,108 64,136 74" />
                    <path d="M160 74 C194 60,228 62,272 76" />
                </svg>
            </div>
            <span class="alt-lnt-kicker">{{ __('routes.lnt_kicker') }}</span>
            <h3>{{ __('routes.lnt_title') }}</h3>
            <p class="alt-lnt-intro">{{ __('routes.lnt_intro') }}</p>
            @foreach (__('routes.lnt_items') as [$strong, $small])
                <div class="alt-lnt-item">
                    <strong>{{ $strong }}</strong>
                    <small>{{ $small }}</small>
                </div>
            @endforeach
            <div class="alt-lnt-footer">
                {{ __('routes.lnt_footer') }}<br>
                <strong>{{ __('routes.lnt_footer_strong') }}</strong>
            </div>
        </div>

        <div class="alt-side-map-left"></div>

        <form class="alt-filters-bar" method="get" action="{{ $indexUrl }}">
            <input type="text" name="route_search" placeholder="{{ __('routes.search_placeholder') }}"
                   @class(['alt-filter-search', 'is-active' => $filters['search'] !== '']) value="{{ $filters['search'] }}"
                   aria-label="{{ __('routes.search_placeholder') }}">

            <select @class(['alt-filter', 'is-active' => $filters['region'] !== '']) name="region" aria-label="{{ __('routes.all_regions') }}">
                <option value="">{{ __('routes.all_regions') }}</option>
                @foreach ($regions as $region)
                    <option value="{{ $region->slug }}" @selected($filters['region'] === $region->slug)>{{ $region->tr('name') }}</option>
                @endforeach
            </select>

            <select @class(['alt-filter', 'is-active' => $filters['difficulty'] !== '']) name="difficulty" aria-label="{{ __('routes.all_difficulties') }}">
                <option value="">{{ __('routes.all_difficulties') }}</option>
                @foreach (['easy', 'moderate', 'hard'] as $level)
                    <option value="{{ $level }}" @selected($filters['difficulty'] === $level)>{{ __("common.difficulty.{$level}") }}</option>
                @endforeach
            </select>

            <select @class(['alt-filter', 'is-active' => $filters['distance'] !== '']) name="distance" aria-label="{{ __('routes.all_distances') }}">
                <option value="">{{ __('routes.all_distances') }}</option>
                @foreach (__('routes.distances') as $value => $label)
                    <option value="{{ $value }}" @selected($filters['distance'] === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select @class(['alt-filter', 'is-active' => $filters['duration'] !== '']) name="duration" aria-label="{{ __('routes.all_durations') }}">
                <option value="">{{ __('routes.all_durations') }}</option>
                @foreach (__('routes.durations') as $value => $label)
                    <option value="{{ $value }}" @selected($filters['duration'] === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <select @class(['alt-filter', 'is-active' => $filters['sort'] !== '']) name="sort" aria-label="{{ __('routes.sort_default') }}">
                <option value="" @selected($filters['sort'] === '')>{{ __('routes.sort_default') }}</option>
                @foreach (__('routes.sorts') as $value => $label)
                    <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <button class="alt-filter-submit" type="submit">{{ __('routes.submit') }}</button>
            <a class="alt-filter-clear" href="{{ $indexUrl }}">{{ __('routes.clear') }}</a>
        </form>

        <section class="alt-routes-grid-section"
                 x-data="routesLoadMore({ url: @js(request()->fullUrl()), page: {{ $page }}, hasMore: @js($hasMore), labels: @js(['more' => __('routes.load_more'), 'loading' => __('routes.loading'), 'none' => __('routes.no_more'), 'error' => __('routes.error')]) })">
            <h2 class="ar-sr-only">{{ __('routes.results_heading') }}</h2>
            <div class="alt-rk-head">
                <div class="alt-rk-count">{!! __('routes.found', ['count' => $total]) !!}</div>
                @if ($followRegion = $regions->firstWhere('slug', $filters['region']))
                    <div class="ar-archive-follow">@include('community.follow-button', ['region' => $followRegion])</div>
                @endif
            </div>
            <div class="alt-rk-grid" x-ref="grid">
                @forelse ($routes as $route)
                    @include('routes.partials.archive-card', ['route' => $route, 'eager' => $loop->first])
                @empty
                    <p class="alt-rk-empty">{{ __('routes.empty') }} <a href="{{ $indexUrl }}">{{ __('routes.clear') }}</a></p>
                @endforelse
            </div>

            @if ($hasMore)
                <div class="alt-load-more-wrap alt-rk-more" x-show="hasMore || label !== @js(__('routes.load_more'))">
                    <button class="alt-load-more-btn alt-ajax-load-more" type="button"
                            data-next-page="{{ $page + 1 }}" data-step="12"
                            :disabled="loading || !hasMore" x-text="label" @click="load()">{{ __('routes.load_more') }}</button>
                </div>
            @endif
        </section>
        @if ($filters['region'] !== '' && ($filteredRegion = $regions->firstWhere('slug', $filters['region'])))
            <x-partners.local :for="$filteredRegion" variant="wide" />
        @endif
        <p></p>
    </div>
</x-layouts.site>
