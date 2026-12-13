@use('App\Support\Events\EventPresenter')
@php
    $locale = app()->getLocale();
    $query = fn (array $extra = []) => array_filter(array_merge(['view' => $view === 'month' ? 'month' : null, 'type' => $type ?: null, 'region' => $regionSlug ?: null], $extra), fn ($v) => $v !== null && $v !== '');
    $regionName = $region?->tr('name');
    $title = $regionName ? __('events.title_region', ['region' => $regionName]) : __('events.title');
@endphp
<x-layouts.site :title="$title" :description="__('events.description')" body-class="page ar-events-page">
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-events">
            <header class="ar-events-hero">
                <x-site.ae-tabs active="events" />
                <span class="alt-kicker">{{ __('events.kicker') }}</span>
                <h1>{{ $title }}</h1>
                <p>{{ __('events.intro') }}</p>
            </header>

            <div class="ar-events-wrap">
                <form method="get" action="{{ lroute('events.index') }}" class="ar-events-filters" role="search" aria-label="{{ __('events.filters') }}">
                    @if ($view === 'month')
                        <input type="hidden" name="view" value="month">
                        @if ($month)<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
                    @endif
                    <label class="ar-sr-only" for="ev-type">{{ __('events.filter_type') }}</label>
                    <select id="ev-type" name="type" onchange="this.form.submit()">
                        <option value="">{{ __('events.all_types') }}</option>
                        @foreach (\App\Models\Event::TYPES as $t)
                            <option value="{{ $t }}" @selected($type === $t)>{{ __('events.types.'.$t) }}</option>
                        @endforeach
                    </select>
                    <label class="ar-sr-only" for="ev-region">{{ __('events.filter_region') }}</label>
                    <select id="ev-region" name="region" onchange="this.form.submit()">
                        <option value="">{{ __('events.all_regions') }}</option>
                        @foreach ($regions as $r)
                            <option value="{{ $r->slug }}" @selected($regionSlug === $r->slug)>{{ $r->tr('name') }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit">{{ __('events.apply') }}</button></noscript>

                    <nav class="ar-events-views" aria-label="{{ __('events.views') }}">
                        <a @class(['is-active' => $view === 'list']) href="{{ lroute('events.index', array_filter(['type' => $type ?: null, 'region' => $regionSlug ?: null])) }}" @if ($view === 'list') aria-current="page" @endif>☰ {{ __('events.view_list') }}</a>
                        <a @class(['is-active' => $view === 'month']) href="{{ lroute('events.index', array_filter(['view' => 'month', 'type' => $type ?: null, 'region' => $regionSlug ?: null])) }}" @if ($view === 'month') aria-current="page" @endif>▦ {{ __('events.view_month') }}</a>
                    </nav>
                </form>

                @if ($view === 'month')
                    @php
                        $prev = $month->subMonth()->format('Y-m');
                        $next = $month->addMonth()->format('Y-m');
                        $weekdays = collect(range(0, 6))->map(fn ($d) => $month->startOfWeek(\Carbon\CarbonInterface::MONDAY)->addDays($d)->locale($locale)->isoFormat('dd'))->all();
                    @endphp
                    <div class="ar-events-month">
                        <div class="ar-events-month-head">
                            <a href="{{ lroute('events.index', $query(['month' => $prev])) }}" aria-label="{{ __('events.prev_month') }}">‹</a>
                            <h2>{{ $month->locale($locale)->isoFormat('MMMM YYYY') }}</h2>
                            <a href="{{ lroute('events.index', $query(['month' => $next])) }}" aria-label="{{ __('events.next_month') }}">›</a>
                        </div>
                        <div class="ar-events-month-grid" role="grid">
                            <div class="ar-events-month-row" role="row">
                                @foreach ($weekdays as $wd)
                                    <span class="ar-events-wd" role="columnheader">{{ $wd }}</span>
                                @endforeach
                            </div>
                            @foreach ($weeks as $week)
                                <div class="ar-events-month-row" role="row">
                                    @foreach ($week as $cell)
                                        <div role="gridcell" @class([
                                            'ar-events-day',
                                            'is-other' => $cell['date']->month !== $month->month,
                                            'is-today' => $cell['date']->isToday(),
                                            'has-events' => $cell['events']->isNotEmpty(),
                                        ])>
                                            <span class="ar-events-day-num">{{ $cell['date']->day }}</span>
                                            @foreach ($cell['events'] as $event)
                                                <a href="{{ lroute('events.show', $event) }}" @class(['ar-events-chip', 'is-'.$event->type, 'is-cancelled' => $event->status === 'cancelled'])>
                                                    <time>{{ EventPresenter::local($event->starts_at)->format('H:i') }}</time> {{ $event->tr('title') }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                        @if (collect($weeks)->flatten(1)->every(fn ($c) => $c['events']->isEmpty()))
                            <p class="ar-events-empty">{{ __('events.empty_month') }}</p>
                        @endif
                    </div>
                @else
                    <div class="ar-events-when">
                        <a @class(['is-active' => ! $past]) href="{{ lroute('events.index', $query()) }}">{{ __('events.upcoming') }}</a>
                        <a @class(['is-active' => $past]) href="{{ lroute('events.index', $query(['when' => 'past'])) }}">{{ __('events.past') }}</a>
                    </div>

                    @forelse ($events->groupBy(fn ($e) => EventPresenter::local($e->starts_at)->format('Y-m')) as $ym => $group)
                        <h2 class="ar-events-month-title">{{ EventPresenter::local($group->first()->starts_at)->isoFormat('MMMM YYYY') }}</h2>
                        <div class="ar-events-list">
                            @foreach ($group as $event)
                                @include('events.partials.card', ['event' => $event])
                            @endforeach
                        </div>
                    @empty
                        <p class="ar-events-empty">{{ $past ? __('events.empty_past') : __('events.empty') }}</p>
                    @endforelse

                    @if ($events->hasPages())
                        <div class="ar-events-pagination">{{ $events->links() }}</div>
                    @endif

                    @if ($outings->isNotEmpty())
                        <section class="ar-events-outings" aria-labelledby="ev-outings">
                            <h2 id="ev-outings">{{ __('events.outings_title') }}</h2>
                            <p>{{ __('events.outings_text') }}</p>
                            <ul>
                                @foreach ($outings as $outing)
                                    <li>
                                        <span class="ar-event-date"><strong>{{ $outing->outing_date->format('d') }}</strong>{{ $outing->outing_date->locale($locale)->isoFormat('MMM') }}</span>
                                        <span>
                                            <a href="{{ lroute('routes.show', $outing->route) }}">{{ $outing->route->tr('title') }}</a>
                                            <small>{{ $outing->outing_date->locale($locale)->isoFormat('dddd') }}, {{ substr((string) $outing->start_time, 0, 5) }} · {{ __('events.outing_spots', ['taken' => $outing->members_count, 'slots' => $outing->slots]) }}</small>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endif

                <aside class="ar-events-cta">
                    <h2>{{ __('events.organise_title') }}</h2>
                    <p>{{ __('events.organise_text') }}</p>
                    <a href="{{ lroute('ecosystem.index') }}">{{ __('events.organise_cta') }} →</a>
                </aside>
            </div>
        </section>
    </div>
</x-layouts.site>
