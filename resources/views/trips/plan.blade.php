@php
    $config = [
        'searchUrl' => lroute('trips.search'),
        'mapUrl' => lroute('trips.draft.map'),
        'gpxUrl' => lroute('trips.draft.gpx'),
        'storeUrl' => route('trips.store'),
        'updateUrl' => $trip ? route('trips.update', $trip) : null,
        'csrf' => csrf_token(),
        'loggedIn' => auth()->check(),
        'initial' => $initial,
        'add' => $add,
        'defaultTitle' => __('trips.default_title'),
        'labels' => [
            'saved' => __('trips.saved'),
            'save_error' => __('trips.save_error'),
            'added' => __('trips.added'),
            'confirm_clear' => __('trips.confirm_clear'),
        ],
    ];
@endphp
<x-layouts.site
    :title="$trip ? __('trips.edit_title', ['title' => $trip->title]) : __('trips.plan_title')"
    :description="__('trips.plan_description')"
    :noindex="(bool) $trip"
    body-class="page ar-disc-page ar-plan-page">
    <div class="ar-disc ar-plan" x-data="arTripPlanner(@js($config))">
        <header class="ar-disc-hero">
            <span class="ar-disc-kicker">{{ __('trips.kicker') }}</span>
            <h1>{{ __('trips.plan_title') }}</h1>
            <p>{{ __('trips.plan_description') }}</p>
            @guest
                <p class="ar-disc-muted">{{ __('trips.guest_note') }}
                    <a href="{{ lroute('home', ['login' => 1]) }}" @click.prevent="$store.auth.open('login')">{{ __('trips.login_to_save') }}</a>
                </p>
            @endguest
            @auth
                <p class="ar-disc-muted"><a href="{{ lroute('trips.index') }}">{{ __('trips.my_trips') }} →</a></p>
            @endauth
        </header>

        <div class="ar-plan-layout">
            {{-- Search: routes and refuges --}}
            <aside class="ar-plan-search" aria-labelledby="ar-plan-search-title">
                <h2 id="ar-plan-search-title">{{ __('trips.search_title') }}</h2>
                <label class="ar-sr-only" for="ar-plan-q">{{ __('trips.search_placeholder') }}</label>
                <input id="ar-plan-q" type="search" class="ar-plan-input" x-model="query" @input.debounce.300ms="search()"
                       placeholder="{{ __('trips.search_placeholder') }}" autocomplete="off">
                <p class="ar-disc-muted">
                    {{ __('trips.adding_to') }}
                    <select x-model.number="activeDay" class="ar-plan-select" aria-label="{{ __('trips.adding_to') }}">
                        <template x-for="(day, d) in days" :key="d">
                            <option :value="d" x-text="dayLabel(d)"></option>
                        </template>
                    </select>
                </p>
                <p class="ar-disc-muted" x-show="searching" x-cloak>{{ __('trips.searching') }}</p>
                <div class="ar-plan-results">
                    <template x-if="results.routes.length">
                        <h3>{{ __('trips.routes') }}</h3>
                    </template>
                    <template x-for="item in results.routes" :key="'r' + item.id">
                        <button type="button" class="ar-plan-result" @click="add(item)">
                            <span class="ar-plan-result-body">
                                <strong x-text="item.title"></strong>
                                <small x-text="stats(item)"></small>
                            </span>
                            <span class="ar-plan-plus" aria-hidden="true">＋</span>
                        </button>
                    </template>
                    <template x-if="results.refuges.length">
                        <h3>{{ __('trips.refuges') }}</h3>
                    </template>
                    <template x-for="item in results.refuges" :key="'h' + item.id">
                        <button type="button" class="ar-plan-result is-refuge" @click="add(item)">
                            <span class="ar-plan-result-body">
                                <strong x-text="'⌂ ' + item.title"></strong>
                                <small x-text="stats(item)"></small>
                            </span>
                            <span class="ar-plan-plus" aria-hidden="true">＋</span>
                        </button>
                    </template>
                    <p class="ar-disc-muted" x-show="searched && !results.routes.length && !results.refuges.length" x-cloak>{{ __('trips.no_results') }}</p>
                </div>
            </aside>

            {{-- Days --}}
            <section class="ar-plan-days" aria-labelledby="ar-plan-days-title">
                <div class="ar-plan-title-row">
                    <label class="ar-sr-only" for="ar-plan-title">{{ __('trips.trip_title') }}</label>
                    <input id="ar-plan-title" type="text" class="ar-plan-input ar-plan-title" x-model="title" maxlength="150" placeholder="{{ __('trips.trip_title') }}">
                    <label class="ar-plan-date">
                        <span>{{ __('trips.starts_on') }}</span>
                        <input type="date" class="ar-plan-input" x-model="startsOn">
                    </label>
                </div>
                <h2 id="ar-plan-days-title" class="ar-sr-only">{{ __('trips.days') }}</h2>

                <template x-for="(day, d) in days" :key="d">
                    <article class="ar-plan-day" :class="{ 'is-active': activeDay === d }" @click="activeDay = d"
                             @dragover.prevent @drop.prevent="dropOn(d, day.length)">
                        <header class="ar-plan-day-head">
                            <span class="ar-plan-day-dot" :style="`background:${color(d)}`"></span>
                            <strong x-text="dayLabel(d)"></strong>
                            <span class="ar-plan-day-stats" x-text="dayStats(d)"></span>
                            <span class="ar-plan-day-tools">
                                <button type="button" @click.stop="moveDay(d, -1)" :disabled="d === 0" aria-label="{{ __('trips.day_up') }}">↑</button>
                                <button type="button" @click.stop="moveDay(d, 1)" :disabled="d === days.length - 1" aria-label="{{ __('trips.day_down') }}">↓</button>
                                <button type="button" @click.stop="removeDay(d)" :disabled="days.length === 1" aria-label="{{ __('trips.remove_day') }}">✕</button>
                            </span>
                        </header>
                        <p class="ar-disc-muted" x-show="!day.length">{{ __('trips.empty_day') }}</p>
                        <ol class="ar-plan-items">
                            <template x-for="(item, i) in day" :key="item.type + item.id + '-' + i">
                                <li class="ar-plan-item" :class="'is-' + item.type" draggable="true"
                                    @dragstart="drag = { d, i }" @dragend="drag = null" @drop.prevent.stop="dropOn(d, i)">
                                    <span class="ar-plan-handle" aria-hidden="true">⋮⋮</span>
                                    <span class="ar-plan-item-body">
                                        <a :href="item.url" x-text="(item.type === 'refuge' ? '⌂ ' : '') + item.title" target="_blank" rel="noopener"></a>
                                        <small x-text="stats(item)"></small>
                                    </span>
                                    <span class="ar-plan-item-tools">
                                        <button type="button" @click.stop="move(d, i, -1)" aria-label="{{ __('trips.up') }}">↑</button>
                                        <button type="button" @click.stop="move(d, i, 1)" aria-label="{{ __('trips.down') }}">↓</button>
                                        <button type="button" @click.stop="remove(d, i)" aria-label="{{ __('trips.remove') }}">✕</button>
                                    </span>
                                </li>
                            </template>
                        </ol>
                    </article>
                </template>

                <button type="button" class="ar-disc-btn is-ghost" @click="addDay()">＋ {{ __('trips.add_day') }}</button>

                <div class="ar-plan-totals">
                    <strong>{{ __('trips.total') }}</strong>
                    <span x-text="totalStats()"></span>
                </div>

                <label class="ar-plan-notes">
                    <span>{{ __('trips.notes') }}</span>
                    <textarea class="ar-plan-input" rows="3" x-model="notes" maxlength="5000"></textarea>
                </label>

                <div class="ar-disc-actions">
                    <a class="ar-disc-btn is-ghost" :href="gpxHref()" :class="{ 'is-disabled': !hasRoutes() }" @click="if (!hasRoutes()) $event.preventDefault()">{{ __('trips.download_gpx') }}</a>
                    @auth
                        <button type="button" class="ar-disc-btn" @click="save()" :disabled="saving || isEmpty()">{{ __('trips.save') }}</button>
                    @else
                        <button type="button" class="ar-disc-btn" @click="$store.auth.open('login')">{{ __('trips.login_to_save') }}</button>
                    @endauth
                    <button type="button" class="ar-disc-btn is-ghost" @click="clear()">{{ __('trips.clear') }}</button>
                </div>
                <p class="ar-nearby-status" role="status" aria-live="polite" x-text="status" x-show="status" x-cloak></p>
                <p x-show="savedUrl" x-cloak class="ar-plan-share">
                    {{ __('trips.share_link') }}: <a :href="savedUrl" x-text="savedUrl"></a>
                </p>
            </section>
        </div>

        <section class="ar-disc-section">
            <h2>{{ __('trips.map_title') }}</h2>
            <x-site.map map-id="plan" :center="[38.6, 23.2, 5.6]" :profile="false" height="480px" :label="__('trips.map_title')" />
        </section>
    </div>
</x-layouts.site>
