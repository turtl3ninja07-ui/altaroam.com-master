<x-layouts.site :title="__('common.not_found_title')" noindex>
    <div class="ar-generic-main">
        <div class="ar-constrained">
            <h1>{{ __('common.not_found_title') }}</h1>
            <p>{{ __('common.not_found_text') }}</p>
            <form role="search" method="get" action="{{ lroute('search') }}" class="wp-block-search__button-outside wp-block-search">
                <label class="wp-block-search__label" for="ar-404-search">{{ __('menu.search') }}</label>
                <div class="wp-block-search__inside-wrapper">
                    <input class="wp-block-search__input" id="ar-404-search" type="search" name="q" required>
                    <button type="submit" class="wp-block-search__button">{{ __('menu.search') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-layouts.site>
