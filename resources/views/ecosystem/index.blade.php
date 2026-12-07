@php
    use App\Support\Community\Ecosystem;
    use App\Support\Community\Img;
    use Illuminate\Support\Str;
@endphp
<x-layouts.site :title="__('ecosystem.archive_title')" :description="__('ecosystem.archive_description')" :ecosystem-css="true"
                body-class="archive post-type-archive post-type-archive-alt_ecosystem wp-custom-logo wp-embed-responsive wp-theme-altaroam">
<div class="alt-eco-archive alt-eco-directory" x-data="ecoDirectory">
    <section class="alt-eco-directory-hero">
        <div class="alt-eco-directory-bg" aria-hidden="true" @if ($heroImage) style="--alt-eco-directory-image:url('{{ $heroImage }}')" @endif></div>
        <div class="alt-eco-wrap alt-eco-directory-hero-inner">
            <div class="alt-eco-directory-copy">
                <span class="alt-eco-directory-kicker">{{ __('ecosystem.kicker') }}</span>
                <h1>{!! __('ecosystem.hero_title') !!}</h1>
                <p>{{ __('ecosystem.hero_text') }}</p>
            </div>
        </div>
    </section>

    <section class="alt-eco-wrap alt-eco-directory-body">
        <div class="alt-eco-directory-filters" data-alt-eco-filters>
            <label class="alt-eco-search-field">
                <span>⌕</span>
                <input type="search" placeholder="{{ __('ecosystem.search_placeholder') }}" x-model="q" data-alt-eco-search>
            </label>

            <select x-model="type" data-alt-eco-type>
                <option value="">{{ __('ecosystem.all_types') }}</option>
                @foreach ($types as $term)
                    <option value="{{ $term->slug }}">{{ Ecosystem::typeName($term) }}</option>
                @endforeach
            </select>

            <select x-model="category" data-alt-eco-category>
                <option value="">{{ __('ecosystem.all_categories') }}</option>
                @foreach ($categories as $term)
                    <option value="{{ $term->slug }}">{{ Ecosystem::categoryName($term) }}</option>
                @endforeach
            </select>

            {{-- Areas and badges have no terms in the data yet; the selects keep the live filter grid layout --}}
            <select x-model="area" data-alt-eco-area>
                <option value="">{{ __('ecosystem.all_areas') }}</option>
            </select>

            <select x-model="badge" data-alt-eco-badge>
                <option value="">{{ __('ecosystem.all_badges') }}</option>
            </select>

            <button type="button" @click="reset()" data-alt-eco-reset>{{ __('ecosystem.reset') }}</button>
        </div>

        <div class="alt-eco-type-chips" aria-label="{{ __('ecosystem.type_chips_label') }}">
            <button type="button" :class="{ 'is-active': type === '' }" @click="type = ''">{{ __('ecosystem.all') }}</button>
            @foreach (Ecosystem::TYPES as $slug)
                <button type="button" :class="{ 'is-active': type === @js($slug) }" @click="type = @js($slug)">{{ __("ecosystem.types.{$slug}") }}</button>
            @endforeach
        </div>

        <div class="alt-eco-directory-head">
            <h2>{{ __('ecosystem.directory_title') }}</h2>
            <label>{{ __('ecosystem.sort') }}
                <select x-model="sort" data-alt-eco-sort>
                    <option value="recent">{{ __('ecosystem.sort_recent') }}</option>
                    <option value="az">{{ __('ecosystem.sort_az') }}</option>
                    <option value="actions">{{ __('ecosystem.sort_actions') }}</option>
                </select>
            </label>
        </div>

        <div class="alt-eco-directory-grid" x-ref="grid" data-alt-eco-grid>
            @foreach ($organizations as $org)
                @php
                    $type = Ecosystem::primaryType($org);
                    $category = Ecosystem::primaryCategory($org);
                    $title = $org->tr('title');
                    $subtitle = $org->tr('subtitle') ?: strip_tags((string) $org->tr('body'));
                    $logo = Img::media($org->logo, 'medium');
                    $hero = Img::media($org->hero, 'large');
                    $location = $org->tr('location');
                    $actions = (int) $org->actions_count;
                @endphp
                <article class="alt-eco-directory-card"
                    data-title="{{ mb_strtolower($title) }}"
                    data-date="{{ $org->created_at?->timestamp }}"
                    data-actions="{{ $actions }}"
                    data-type="{{ $org->types->pluck('slug')->implode(' ') }}"
                    data-category="{{ $org->categories->pluck('slug')->implode(' ') }}"
                    data-area=""
                    data-badge="">
                    <a href="{{ lroute('ecosystem.show', $org) }}" class="alt-eco-directory-card-link">
                        <div class="alt-eco-directory-cover" @if ($hero) style="background-image:url('{{ $hero }}')" @endif>
                            <span class="alt-eco-directory-label type-{{ $type?->slug ?? 'ecosystem' }}">{{ Ecosystem::typeName($type, 'EcoSystem') }}</span>
                        </div>
                        <div class="alt-eco-directory-card-body">
                            @if ($logo)<img class="alt-eco-directory-logo" src="{{ $logo }}" alt="" width="76" height="76" loading="lazy" decoding="async">@endif
                            <h3>{{ $title }}</h3>
                            @if ($category)<span class="alt-eco-directory-category">{{ Ecosystem::categoryName($category) }}</span>@endif
                            <p>{{ Str::words(trim(preg_replace('/\s+/u', ' ', $subtitle)), 22, '…') }}</p>
                            <div class="alt-eco-directory-meta">
                                @if ($location)<span>⌖ {{ $location }}</span>@endif
                                <span>◎ {{ __('ecosystem.card_actions', ['count' => $actions]) }}</span>
                            </div>
                            <strong>{{ __('ecosystem.view_profile') }}</strong>
                        </div>
                    </a>
                </article>
            @endforeach
        </div>

        <div class="alt-eco-empty" x-show="visible === 0" @if ($organizations->isNotEmpty()) style="display:none;" @endif>
            <h3>{{ __('ecosystem.empty_title') }}</h3>
            <p>{{ __('ecosystem.empty_text') }}</p>
        </div>

        <div class="alt-eco-directory-cta">
            <div>
                <span>♧</span>
                <h3>{{ __('ecosystem.cta_title') }}</h3>
                <p>{{ __('ecosystem.cta_text') }}</p>
            </div>
            {{-- The legacy "add my organisation" modal only e-mailed the admin; it now goes to the contact form --}}
            <a href="{{ lroute('contact') }}" class="alt-eco-directory-join-btn">{{ __('ecosystem.cta_button') }}</a>
        </div>
    </section>
</div>
</x-layouts.site>
