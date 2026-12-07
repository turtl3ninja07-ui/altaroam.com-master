@php
    $regionName = $region?->tr('name');
    $title = $regionName ? __('partners.title_region', ['region' => $regionName]) : __('partners.title');
    $chip = fn (array $extra) => lroute('partners.index', array_filter(array_merge(['category' => $category ?: null, 'region' => $regionSlug ?: null], $extra)));
@endphp
<x-layouts.site :title="$title" :description="__('partners.description')" body-class="page ar-partners-page">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-events ar-partners">
            <header class="ar-events-hero">
                <span class="alt-kicker">{{ __('partners.kicker') }}</span>
                <h1>{{ $title }}</h1>
                <p>{{ __('partners.intro') }}</p>
                <a class="ar-hero-link" href="{{ lroute('partners.become') }}">{{ __('partners.become.cta') }} →</a>
            </header>

            <div class="ar-events-wrap">
                <nav class="ar-partner-chips" aria-label="{{ __('partners.filter_category') }}">
                    <a @class(['is-active' => $category === '']) href="{{ $chip(['category' => null]) }}">{{ __('partners.all_categories') }}</a>
                    @foreach (\App\Models\LocalPartner::CATEGORIES as $c)
                        <a @class(['is-active' => $category === $c]) href="{{ $chip(['category' => $c]) }}">{{ __('partners.categories_plural.'.$c) }}</a>
                    @endforeach
                </nav>
                <form method="get" action="{{ lroute('partners.index') }}" class="ar-events-filters">
                    @if ($category)<input type="hidden" name="category" value="{{ $category }}">@endif
                    <label class="ar-sr-only" for="pt-region">{{ __('partners.filter_region') }}</label>
                    <select id="pt-region" name="region" onchange="this.form.submit()">
                        <option value="">{{ __('partners.all_regions') }}</option>
                        @foreach ($regions as $r)
                            <option value="{{ $r->slug }}" @selected($regionSlug === $r->slug)>{{ $r->tr('name') }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit">{{ __('events.apply') }}</button></noscript>
                </form>

                @if ($partners->isEmpty())
                    <p class="ar-events-empty">{{ __('partners.empty') }}</p>
                @else
                    <div class="ar-partner-grid is-directory">
                        @foreach ($partners as $partner)
                            @include('partners.partials.card', ['partner' => $partner, 'full' => true])
                        @endforeach
                    </div>
                    @if ($partners->hasPages())
                        <div class="ar-events-pagination">{{ $partners->links() }}</div>
                    @endif
                @endif

                <p class="ar-local-partners-note">{{ __('partners.disclosure') }}</p>
            </div>
        </section>
    </div>
</x-layouts.site>
