{{--
    "Share my hike" page. Public (/hike/{token}) when $secret is null; the creator's
    manage page (/hike/{token}/manage/{secret}) adds the share tools and status actions.
--}}
@php
    $locale = app()->getLocale();
    $tz = \App\Models\HikePlan::TIMEZONE;
    $when = fn ($value) => $value->copy()->timezone($tz)->locale($locale)->isoFormat('dddd D MMMM YYYY, HH:mm');
    $short = fn ($value) => $value->copy()->timezone($tz)->locale($locale)->isoFormat('ddd D MMM, HH:mm');
    $status = $plan->status();
    $routeTitle = $trail?->tr('title') ?: __('safety.hike.page_title_generic');
    $routePublic = $trail && $trail->status === 'published' && ! $trail->trashed();
    $hasMap = $routePublic && ($trail->gpx || ($trail->start_lat !== null && $trail->start_lng !== null));
    $shareUrl = $plan->shareUrl($locale);
    $shareText = __('safety.hike.share_text', ['title' => $routeTitle, 'start' => $short($plan->starts_at), 'return' => $short($plan->expected_return_at)]);
    $hours = fn (int $minutes) => $minutes < 60 ? __('safety.hike.minutes', ['count' => $minutes]) : trans_choice('safety.hike.hours', intdiv($minutes, 60), ['count' => intdiv($minutes, 60)]);
@endphp
<x-layouts.site
    :title="$secret ? __('safety.hike.manage_title') : __('safety.hike.page_title', ['title' => $routeTitle])"
    :description="__('safety.hike.intro')"
    :canonical="$shareUrl"
    :noindex="true"
    body-class="ar-hike-page">
    <x-slot:alternates></x-slot:alternates>
    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-hike"
                 x-data="arHikePlan(@js(['returnAt' => $plan->expected_return_at->toIso8601String(), 'finished' => $plan->finished_at !== null, 'shareUrl' => $shareUrl, 'shareText' => $shareText, 'title' => __('safety.hike.page_title', ['title' => $routeTitle])]))">

            <header class="ar-hike-head">
                <span class="ar-hike-kicker">🛟 {{ __('safety.hike.kicker') }}</span>
                <h1>{{ $secret ? __('safety.hike.manage_title') : __('safety.hike.page_title_generic') }}</h1>
                <p class="ar-hike-lead">
                    @if ($secret)
                        {{ __('safety.hike.manage_keep') }}
                    @elseif ($plan->contact_name)
                        {{ __('safety.hike.shared_by', ['name' => $plan->contact_name]) }}
                    @else
                        {{ __('safety.hike.shared_anonymous') }}
                    @endif
                </p>
            </header>

            @if (session('hike_created'))
                <p class="ar-hike-flash" role="status">✓ {{ __('safety.hike.created') }}</p>
            @elseif (session('hike_status') === 'finished')
                <p class="ar-hike-flash" role="status">✓ {{ __('safety.hike.flash_finished') }}</p>
            @elseif (session('hike_status') === 'extended')
                <p class="ar-hike-flash" role="status">✓ {{ __('safety.hike.flash_extended') }}</p>
            @endif

            {{-- Status: server-rendered, flipped to "overdue" client-side when the return time passes while the page is open --}}
            <div class="ar-hike-status ar-hike-status--{{ $status }}" data-status="{{ $status }}"
                 :class="{ 'ar-hike-status--overdue': overdue, 'ar-hike-status--{{ $status }}': !overdue }">
                <strong class="ar-hike-status-label">
                    <span x-show="!overdue">{{ __("safety.hike.status.{$status}") }}</span>
                    <span x-show="overdue" x-cloak>{{ __('safety.hike.status.overdue') }}</span>
                </strong>
                <p>
                    <span x-show="!overdue">{{ __("safety.hike.status_text.{$status}", ['time' => $plan->finished_at ? $short($plan->finished_at) : '']) }}</span>
                    <span x-show="overdue" x-cloak>{{ __('safety.hike.status_text.overdue') }}</span>
                </p>
                <p class="ar-hike-overdue-help" @if ($status !== 'overdue') x-show="overdue" x-cloak @endif>{{ __('safety.hike.overdue_help') }}</p>
            </div>

            @if ($secret)
                <section class="ar-hike-panel ar-hike-share" aria-labelledby="ar-hike-share-title">
                    <h2 id="ar-hike-share-title">{{ __('safety.hike.share_link') }}</h2>
                    <div class="ar-hike-link">
                        <input type="text" readonly value="{{ $shareUrl }}" aria-label="{{ __('safety.hike.share_link') }}" @focus="$event.target.select()">
                        <button type="button" class="ar-hike-btn" @click="copy()">
                            <span x-show="!copied">{{ __('safety.hike.copy') }}</span><span x-show="copied" x-cloak>{{ __('safety.hike.copied') }} ✓</span>
                        </button>
                    </div>
                    <div class="ar-hike-share-buttons">
                        <a class="ar-hike-btn ar-hike-btn--whatsapp" href="https://wa.me/?text={{ rawurlencode($shareText.' '.$shareUrl) }}" target="_blank" rel="noopener">{{ __('safety.hike.whatsapp') }}</a>
                        <button type="button" class="ar-hike-btn" x-show="canShare" x-cloak @click="share()">{{ __('safety.hike.share') }}</button>
                    </div>

                    <div class="ar-hike-manage">
                        @if ($plan->finished_at === null)
                            <form method="POST" action="{{ route('hike.finish', ['plan' => $plan, 'secret' => $secret]) }}">
                                @csrf
                                <button type="submit" class="ar-hike-btn ar-hike-btn--safe">✓ {{ __('safety.hike.back_safe') }}</button>
                            </form>
                        @else
                            <p class="ar-hike-hint">{{ __('safety.hike.reopen_hint') }}</p>
                        @endif
                        <form method="POST" action="{{ route('hike.extend', ['plan' => $plan, 'secret' => $secret]) }}" class="ar-hike-extend">
                            @csrf
                            <span>{{ __('safety.hike.extend') }}</span>
                            @foreach ($extendSteps as $minutes)
                                <button type="submit" name="minutes" value="{{ $minutes }}" class="ar-hike-chip">{{ __('safety.hike.extend_by', ['label' => $hours($minutes)]) }}</button>
                            @endforeach
                        </form>
                    </div>
                </section>
            @endif

            <div class="ar-hike-grid">
                <section class="ar-hike-panel" aria-labelledby="ar-hike-details-title">
                    <h2 id="ar-hike-details-title">{{ __('safety.hike.details') }}</h2>
                    <dl class="ar-hike-details">
                        <div>
                            <dt>{{ __('safety.hike.route') }}</dt>
                            <dd>
                                @if ($routePublic)
                                    <a href="{{ lroute('routes.show', $trail) }}">{{ $routeTitle }}</a>
                                @else
                                    {{ $routeTitle }}
                                @endif
                            </dd>
                        </div>
                        <div><dt>{{ __('safety.hike.start') }}</dt><dd>{{ $when($plan->starts_at) }}</dd></div>
                        <div><dt>{{ __('safety.hike.return') }}</dt><dd><strong>{{ $when($plan->expected_return_at) }}</strong></dd></div>
                        <div><dt>{{ __('safety.hike.group') }}</dt><dd>{{ trans_choice('safety.hike.people', $plan->group_size, ['count' => $plan->group_size]) }}</dd></div>
                        @if ($plan->contact_name)
                            <div><dt>{{ __('safety.hike.contact') }}</dt><dd>{{ $plan->contact_name }}</dd></div>
                        @endif
                        @if ($plan->notes)
                            <div class="is-wide"><dt>{{ __('safety.hike.notes_label') }}</dt><dd>{!! nl2br(e($plan->notes)) !!}</dd></div>
                        @endif
                    </dl>
                    <p class="ar-hike-hint">{{ __('safety.hike.times_zone') }}@if ($plan->extensions) · {{ trans_choice('safety.hike.extended', $plan->extensions, ['count' => $plan->extensions]) }}@endif</p>
                </section>

                <aside class="ar-hike-emergency" aria-labelledby="ar-hike-112">
                    <h2 id="ar-hike-112">{{ __('safety.hike.emergency_title') }}</h2>
                    <p>{{ __('safety.hike.emergency_text') }}</p>
                    <a class="ar-hike-call" href="tel:112">📞 {{ __('safety.hike.call_112') }}</a>
                </aside>
            </div>

            @if ($routePublic)
                @include('safety.alerts.banner', ['hazardAlerts' => app(\App\Support\Safety\Hazards::class)->forRoute($trail)])
            @endif

            @if ($hasMap)
                <section class="ar-hike-panel ar-hike-map" aria-labelledby="ar-hike-map-title">
                    <h2 id="ar-hike-map-title">{{ __('safety.hike.map') }}</h2>
                    <x-site.map :url="route('routes.map', $trail)" :label="__('safety.hike.map')" />
                </section>
            @endif

            @if ($routePublic)
                <div class="ar-hike-weather">
                    @include('routes.partials.conditions', ['trail' => $trail])
                </div>
            @endif

            <p class="ar-hike-expires">{{ __('safety.hike.expires', ['date' => $plan->expiresAt()->timezone($tz)->locale($locale)->isoFormat('D MMMM YYYY')]) }}</p>
        </section>
    </div>
</x-layouts.site>
