<x-layouts.site
    :title="__('guides.title')"
    :description="__('guides.hero_text')"
    body-class="wp-singular page-template-default page page-id-2647">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="alt-guides-page">

            <div class="alt-guides-hero">
                <div class="alt-guides-hero-overlay"></div>
                <div class="alt-guides-hero-inner">
                    <span class="alt-guides-kicker">{{ __('guides.kicker') }}</span>
                    <h1>{{ __('guides.title') }}</h1>
                    <p>{{ __('guides.hero_text') }}</p>
                </div>
            </div>

            <div class="alt-guides-wrap">

                <form class="alt-guides-filters" method="get" action="{{ lroute('guides.index') }}" role="search">
                    <div class="alt-guide-cats">
                        @foreach (\App\Http\Controllers\GuideController::FILTERS as $key)
                            <a @class(['active' => $category === $key])
                               href="{{ lroute('guides.index', array_filter(['guide_category' => $key === 'all' ? null : $key, 'guide_search' => $search ?: null])) }}">{{ __("guides.filters.{$key}") }}</a>
                        @endforeach
                    </div>

                    <div class="alt-guide-search">
                        @if ($category !== 'all')
                            <input type="hidden" name="guide_category" value="{{ $category }}">
                        @endif
                        <input type="text" name="guide_search" placeholder="{{ __('guides.search_placeholder') }}"
                               aria-label="{{ __('guides.search_placeholder') }}" value="{{ $search }}">
                        <button type="submit" aria-label="{{ __('guides.search_submit') }}">⌕</button>
                    </div>
                </form>

                @if ($guides->isNotEmpty())
                    <div class="alt-guides-grid">
                        @foreach ($guides as $guide)
                            @include('guides.partials.card', ['guide' => $guide, 'eager' => $loop->first])
                        @endforeach
                    </div>

                    @if ($guides->hasPages())
                        <nav class="alt-guides-pagination" aria-label="{{ __('guides.title') }}">
                            @unless ($guides->onFirstPage())
                                <a class="prev page-numbers" href="{{ $guides->previousPageUrl() }}" aria-label="{{ __('guides.prev') }}">‹</a>
                            @endunless
                            @foreach ($guides->getUrlRange(1, $guides->lastPage()) as $page => $url)
                                @if ($page === $guides->currentPage())
                                    <span aria-current="page" class="page-numbers current">{{ $page }}</span>
                                @else
                                    <a class="page-numbers" href="{{ $url }}">{{ $page }}</a>
                                @endif
                            @endforeach
                            @if ($guides->hasMorePages())
                                <a class="next page-numbers" href="{{ $guides->nextPageUrl() }}" aria-label="{{ __('guides.next') }}">›</a>
                            @endif
                        </nav>
                    @endif
                @else
                    <div class="alt-guides-empty">
                        <h3>{{ __('guides.empty_title') }}</h3>
                        <p>{{ __('guides.empty_text') }}</p>
                    </div>
                @endif

                <div class="alt-guides-newsletter">
                    <div>
                        <span>✉</span>
                        <h3>{{ __('guides.newsletter_title') }}</h3>
                        <p>{{ __('guides.newsletter_text') }}</p>
                    </div>
                    <div class="alt-guides-newsletter-form">
                        <x-site.newsletter source="guides" success="toast" />
                    </div>
                </div>

            </div>
        </section>
    </div>
</x-layouts.site>
