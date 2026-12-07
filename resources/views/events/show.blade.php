@use('App\Support\Events\EventPresenter')
@php
    $title = $event->tr('title');
    $org = $event->organization;
    $orgPublic = $org && \App\Support\Seo\PublicContent::isPublic($org);
    $route = $event->route?->status === 'published' ? $event->route : null;
    $hasPoint = $event->latitude !== null && $event->longitude !== null;
    $routeMap = $route && $route->gpx()->exists();
    $signupErrors = $errors->getBag('signup');
    $flash = session('signup');
    $user = auth()->user();
    $image = \App\Support\Community\Img::media($event->thumbnail, 'large');
    $description = $event->tr('seo_description') ?: ($event->tr('excerpt') ? strip_tags($event->tr('excerpt')) : __('events.detail_description', ['title' => $title, 'when' => EventPresenter::when($event)]));
@endphp
<x-layouts.site
    :title="$event->tr('seo_title') ?: $title"
    :description="$description"
    :og-image="$image"
    :noindex="$preview"
    body-class="page ar-events-page ar-event-single">
    @unless ($preview)
        @push('jsonld')
            {!! EventPresenter::jsonLd($event) !!}
        @endpush
    @endunless

    <div class="entry-content alignfull wp-block-post-content is-layout-flow">
        <section class="ar-events ar-event-detail">
            @if ($preview)
                <div class="ar-event-preview" role="status">{{ __('events.preview_notice', ['status' => __('events.statuses.'.$event->status)]) }}</div>
            @endif

            <header class="ar-events-hero ar-event-hero" @if ($image) style="--ar-event-hero: url('{{ $image }}')" @endif>
                <a class="alt-refuge-back" href="{{ lroute('events.index') }}">← {{ __('events.back') }}</a>
                <span class="alt-kicker">{{ __('events.types.'.$event->type) }}@if ($event->region) · {{ $event->region->tr('name') }}@endif</span>
                <h1>{{ $title }}</h1>
                <p class="ar-event-when">📅 {{ EventPresenter::when($event) }}</p>
                @if ($event->status === 'cancelled')
                    <p class="ar-event-badge is-cancelled">{{ __('events.cancelled_notice') }}</p>
                @elseif ($event->isPast())
                    <p class="ar-event-badge">{{ __('events.past_notice') }}</p>
                @endif
            </header>

            <div class="ar-events-wrap ar-event-layout">
                <div class="ar-event-main">
                    @if (filled($event->tr('excerpt')))
                        <p class="ar-event-lead">{{ strip_tags($event->tr('excerpt')) }}</p>
                    @endif
                    @if (filled($event->tr('body')))
                        <div class="ar-event-content">{!! $event->tr('body') !!}</div>
                    @endif

                    @if ($hasPoint || $routeMap)
                        <section class="ar-event-map" aria-labelledby="ev-map">
                            <h2 id="ev-map">{{ __('events.map') }}</h2>
                            <x-site.map
                                :url="$routeMap ? route('routes.map', $route) : null"
                                :markers="$hasPoint ? [['lat' => $event->latitude, 'lng' => $event->longitude, 'label' => $event->tr('meeting_point') ?: $title, 'type' => 'start']] : []"
                                :profile="false"
                                :label="__('events.map_label', ['title' => $title])" />
                        </section>
                    @endif

                    <section id="signup" class="ar-event-signup" aria-labelledby="ev-signup"
                             @if ($flash || $signupErrors->any()) x-data x-init="$el.scrollIntoView({ block: 'start' })" @endif>
                        <h2 id="ev-signup">{{ __('events.signup.title') }}</h2>

                        @if ($mine && $mine->status !== 'cancelled')
                            <div @class(['ar-event-status', 'is-'.$mine->status]) role="status">
                                <strong>{{ $mine->status === 'confirmed' ? __('events.signup.you_are_in') : __('events.signup.you_are_waitlisted') }}</strong>
                                <p>{{ $flash === 'exists' ? __('events.signup.already') : ($mine->status === 'confirmed' ? __('events.signup.confirmed_text', ['email' => $mine->email]) : __('events.signup.waitlist_text', ['email' => $mine->email])) }}</p>
                                <a href="{{ lroute('events.registration', $mine) }}">{{ __('events.signup.manage') }} →</a>
                            </div>
                        @elseif ($event->acceptsRegistrations())
                            @if ($event->isFull())
                                <p class="ar-event-note">{{ __('events.signup.full_note') }}</p>
                            @endif
                            <form method="post" action="{{ lroute('events.register', $event) }}" class="ar-stay-form" novalidate>
                                @csrf
                                @if ($signupErrors->any())
                                    <div class="ar-stay-errors" role="alert">{{ $signupErrors->first('event') ?: __('events.signup.errors') }}</div>
                                @endif
                                @if ($user)
                                    <p class="ar-event-note">{{ __('events.signup.as_user', ['name' => $user->display_name, 'email' => $user->email]) }}</p>
                                @else
                                    <div class="ar-stay-row">
                                        @foreach (['name' => ['text', 'name'], 'email' => ['email', 'email']] as $name => [$type, $ac])
                                            <div @class(['ar-stay-field', 'has-error' => $signupErrors->has($name)])>
                                                <label for="ev-{{ $name }}">{{ __('events.signup.'.$name) }} <span aria-hidden="true">*</span></label>
                                                <input type="{{ $type }}" id="ev-{{ $name }}" name="{{ $name }}" value="{{ old($name) }}" autocomplete="{{ $ac }}" required
                                                       @if ($signupErrors->has($name)) aria-invalid="true" aria-describedby="ev-{{ $name }}-error" @endif>
                                                @if ($signupErrors->has($name))<span class="ar-stay-error" id="ev-{{ $name }}-error">{{ $signupErrors->first($name) }}</span>@endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="ar-stay-row">
                                    <div @class(['ar-stay-field', 'has-error' => $signupErrors->has('phone')])>
                                        <label for="ev-phone">{{ __('events.signup.phone') }}</label>
                                        <input type="tel" id="ev-phone" name="phone" value="{{ old('phone') }}" autocomplete="tel">
                                        @if ($signupErrors->has('phone'))<span class="ar-stay-error">{{ $signupErrors->first('phone') }}</span>@endif
                                    </div>
                                    <div @class(['ar-stay-field', 'has-error' => $signupErrors->has('spots')])>
                                        <label for="ev-spots">{{ __('events.signup.spots') }}</label>
                                        <select id="ev-spots" name="spots">
                                            @foreach (range(1, \App\Models\Event::MAX_SPOTS) as $n)
                                                <option value="{{ $n }}" @selected((int) old('spots', 1) === $n)>{{ $n }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="ar-stay-hp" aria-hidden="true">
                                    <label for="ev-website">Website</label>
                                    <input type="text" id="ev-website" name="website" value="" tabindex="-1" autocomplete="off">
                                </div>
                                <div @class(['ar-stay-consent', 'has-error' => $signupErrors->has('consent')])>
                                    <label>
                                        <input type="checkbox" name="consent" value="1" @checked(old('consent')) required>
                                        <span>{!! __('events.signup.consent', ['privacy' => '<a href="'.e(lroute('privacy')).'" target="_blank" rel="noopener">'.e(__('stays.form.privacy')).'</a>']) !!}</span>
                                    </label>
                                    @if ($signupErrors->has('consent'))<span class="ar-stay-error">{{ $signupErrors->first('consent') }}</span>@endif
                                </div>
                                <button type="submit" class="ar-stay-submit">{{ $event->isFull() ? __('events.signup.join_waitlist') : __('events.signup.submit') }}</button>
                            </form>
                        @else
                            <p class="ar-event-note">{{ $event->status === 'cancelled' ? __('events.cancelled_notice') : __('events.signup.closed') }}</p>
                        @endif
                    </section>
                </div>

                <aside class="ar-event-side">
                    <div class="alt-refuge-panel">
                        <h2 class="alt-refuge-heading">{{ __('events.details') }}</h2>
                        <dl class="ar-event-facts">
                            <div><dt>{{ __('events.when') }}</dt><dd>{{ EventPresenter::when($event) }}</dd></div>
                            @if (filled($event->tr('meeting_point')))
                                <div><dt>{{ __('events.meeting_point') }}</dt><dd>📍 {{ $event->tr('meeting_point') }}</dd></div>
                            @endif
                            @if ($route)
                                <div><dt>{{ __('events.route') }}</dt><dd><a href="{{ lroute('routes.show', $route) }}">{{ $route->tr('title') }} →</a></dd></div>
                            @endif
                            @if ($event->region)
                                <div><dt>{{ __('events.region') }}</dt><dd>{{ $event->region->tr('name') }}</dd></div>
                            @endif
                            <div>
                                <dt>{{ __('events.capacity') }}</dt>
                                <dd>
                                    @if ($event->capacity)
                                        {{ trans_choice('events.spots_left', $spotsLeft, ['count' => $spotsLeft]) }} / {{ $event->capacity }}
                                        @if ($waitlistCount) · {{ trans_choice('events.waitlist_count', $waitlistCount, ['count' => $waitlistCount]) }}@endif
                                    @else
                                        {{ __('events.unlimited') }}
                                    @endif
                                </dd>
                            </div>
                            @if ($org)
                                <div>
                                    <dt>{{ __('events.organiser') }}</dt>
                                    <dd>@if ($orgPublic)<a href="{{ lroute('ecosystem.show', $org) }}">{{ $org->tr('title') }} →</a>@else{{ $org->tr('title') }}@endif</dd>
                                </div>
                            @endif
                        </dl>
                        @unless ($event->status === 'cancelled')
                            <div class="ar-event-cal">
                                <a href="{{ route('events.ics', $event) }}" download>📆 {{ __('events.add_ics') }}</a>
                                <a href="{{ EventPresenter::googleCalendarUrl($event) }}" target="_blank" rel="noopener">{{ __('events.add_google') }} ↗</a>
                            </div>
                        @endunless
                    </div>
                    @if ($route)
                        <x-partners.local :for="$route" :limit="3" />
                    @endif
                </aside>
            </div>
        </section>
    </div>
</x-layouts.site>
