{{-- Community: recent hikes (public hike logs), ratings + difficulty votes, "log a hike" form, region follows, photo lightbox --}}
@use('App\Models\HikeLog')
@use('App\Models\RouteRating')
@use('App\Support\Community\Hikes')
@use('App\Support\Community\Img')
@use('App\Support\Community\Ratings')
@if ($trail->status === 'published')
@php
    $hikeLocale = app()->getLocale();
    $hikeDate = fn ($value) => $value ? $value->copy()->locale($hikeLocale)->isoFormat('D MMMM YYYY') : null;
    ['count' => $hikeCount, 'last' => $lastHiked] = Hikes::routeStats($trail);
    $hikes = $hikeCount ? Hikes::recentForRoute($trail, 6) : collect();
    $ratingSummary = Ratings::summary($trail);
    $hikePhotos = $hikeCount ? Hikes::publicPhotos($trail, 48)->map(fn ($p) => Hikes::photoItem($p))->values() : collect();
    $me = auth()->user();
    $myRating = $me ? RouteRating::where('user_id', $me->id)->where('route_id', $trail->id)->first() : null;
    $hikeErrors = $errors->getBag('hike');
    $ratingErrors = $errors->getBag('rating');
    $hikeStatus = session('hike_status');
    // Also used by the JSON-LD (SeoPage loadMissing), so loaded once
    $followRegions = $trail->loadMissing('regions')->regions;
    if ($hikeLocale !== config('app.default_locale')) {
        $followRegions->loadMissing('translations');
    }
    $oldConditions = (array) old('conditions', []);
    $decimal = fn ($n) => number_format((float) $n, 1, $hikeLocale === 'el' ? ',' : '.', '');
    $hikeConfig = [
        'photos' => $hikePhotos->all(),
        'formOpen' => $hikeErrors->any(),
        'rating' => (int) old('rating', 0),
    ];
@endphp
<section id="hikes" class="ar-v3-section ar-hikes-section" x-data="arHikes(@js($hikeConfig))"
         @ar-photo-open.window="openId($event.detail.id, $event.detail)" @keydown.window.escape="close()">
    <div class="ar-hikes-head">
        <div>
            <h2>{{ __('community.hikes.title') }}</h2>
            <p class="ar-hikes-intro">
                @if ($lastHiked)
                    <strong class="ar-hikes-last">{{ __('community.hikes.last_hiked', ['date' => $hikeDate($lastHiked)]) }}</strong>
                    · {{ trans_choice('community.hikes.count', $hikeCount, ['count' => $hikeCount]) }}
                @else
                    {{ __('community.hikes.none_yet') }}
                @endif
            </p>
        </div>
        @include('community.save-button', ['route' => $trail, 'variant' => 'page'])
    </div>

    @if ($hikeStatus)
        <div class="ar-hikes-flash" role="status">✓ {{ $hikeStatus }}</div>
    @endif

    {{-- Ratings + perceived difficulty --}}
    <div class="ar-rating-summary">
        <div class="ar-rating-score">
            @if ($ratingSummary['count'])
                <strong>{{ $decimal($ratingSummary['avg']) }}</strong>
                <span class="ar-stars" aria-hidden="true" style="--rating: {{ $ratingSummary['avg'] }}"></span>
                <small>{{ trans_choice('community.ratings.count', $ratingSummary['count'], ['count' => $ratingSummary['count']]) }}</small>
                <span class="ar-sr-only">{{ __('community.ratings.average_sr', ['avg' => $decimal($ratingSummary['avg']), 'count' => $ratingSummary['count']]) }}</span>
            @else
                <span class="ar-stars" aria-hidden="true" style="--rating: 0"></span>
                <small>{{ __('community.ratings.none') }}</small>
            @endif
        </div>
        <div class="ar-difficulty-votes">
            <span class="ar-difficulty-votes-title">{{ __('community.ratings.difficulty_title') }}</span>
            @if ($ratingSummary['votes'])
                <ul>
                    @foreach ($ratingSummary['difficulty'] as $level => $votes)
                        @php $pct = (int) round($votes / $ratingSummary['votes'] * 100); @endphp
                        <li class="ar-voted-{{ $level }}">
                            <span>{{ __("common.difficulty.{$level}") }}</span>
                            <span class="ar-vote-bar"><b style="width: {{ $pct }}%"></b></span>
                            <span class="ar-vote-pct">{{ $pct }}% <small>({{ $votes }})</small></span>
                        </li>
                    @endforeach
                </ul>
            @else
                <small>{{ __('community.ratings.no_votes') }}</small>
            @endif
        </div>

        @auth
            <form method="post" action="{{ route('routes.rating.store', $trail) }}" class="ar-rate-form">
                @csrf
                <input type="hidden" name="locale" value="{{ $hikeLocale }}">
                <fieldset class="ar-star-input">
                    <legend>{{ $myRating?->rating ? __('community.ratings.yours') : __('community.ratings.rate') }}</legend>
                    @for ($i = 5; $i >= 1; $i--)
                        <input type="radio" id="rate-{{ $i }}" name="rating" value="{{ $i }}" @checked((int) $myRating?->rating === $i)>
                        <label for="rate-{{ $i }}" title="{{ trans_choice('community.ratings.stars', $i, ['count' => $i]) }}"><span class="ar-sr-only">{{ trans_choice('community.ratings.stars', $i, ['count' => $i]) }}</span>★</label>
                    @endfor
                </fieldset>
                <fieldset class="ar-chip-input">
                    <legend>{{ __('community.ratings.difficulty_vote') }}</legend>
                    @foreach (RouteRating::DIFFICULTIES as $level)
                        <label class="ar-chip"><input type="radio" name="difficulty" value="{{ $level }}" @checked($myRating?->difficulty === $level)><span>{{ __("common.difficulty.{$level}") }}</span></label>
                    @endforeach
                </fieldset>
                <button type="submit" class="ar-hikes-btn is-small">{{ __('community.ratings.submit') }}</button>
                @if ($ratingErrors->any())
                    <p class="ar-hikes-error" role="alert">{{ $ratingErrors->first() }}</p>
                @endif
            </form>
        @endauth
    </div>

    {{-- Recent public hike logs --}}
    @if ($hikes->isNotEmpty())
        <ul class="ar-hike-list">
            @foreach ($hikes as $log)
                @php
                    $hiker = $log->user;
                    $hikerName = $hiker?->display_name ?: $hiker?->username ?: __('community.hikes.anonymous');
                    $reportHtml = Hikes::reportHtml($log->report);
                @endphp
                <li class="ar-hike" id="hike-{{ $log->id }}">
                    <div class="ar-hike-head">
                        @if ($hiker)
                            <img class="ar-hike-avatar" src="{{ Img::avatar($hiker, 64) }}" alt="" width="40" height="40" loading="lazy">
                        @endif
                        <div>
                            @if ($hiker && $hiker->slug)
                                <a class="ar-hike-name" href="{{ lroute('passport', $hiker) }}">{{ $hikerName }}</a>
                            @else
                                <span class="ar-hike-name">{{ $hikerName }}</span>
                            @endif
                            <time datetime="{{ $log->hiked_on->toDateString() }}">{{ __('community.hikes.hiked_on', ['date' => $hikeDate($log->hiked_on)]) }}</time>
                        </div>
                    </div>
                    @if ($log->conditions)
                        <div class="ar-hike-conditions">
                            @foreach ($log->conditions as $condition)
                                <span class="ar-chip-static">{{ __("community.conditions.{$condition}") }}</span>
                            @endforeach
                        </div>
                    @endif
                    @if ($reportHtml !== '')
                        <div class="ar-hike-report">{!! $reportHtml !!}</div>
                    @endif
                    @if ($log->photos->isNotEmpty())
                        <div class="ar-hike-photos">
                            @foreach ($log->photos as $photo)
                                @if ($thumb = Img::media($photo->media, 'medium') ?? Img::media($photo->media))
                                    <a href="{{ Img::media($photo->media) }}" @click.prevent="openId({{ $photo->id }})" aria-label="{{ __('community.photos.open') }}">
                                        <img src="{{ $thumb }}" alt="{{ __('community.photos.alt', ['name' => $hikerName]) }}" loading="lazy" decoding="async">
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                    @auth
                        @if ($me->id !== $log->user_id)
                            <details class="ar-hike-flag">
                                <summary>{{ __('community.hikes.report') }}</summary>
                                <form method="post" action="{{ route('hikes.report', $log) }}">
                                    @csrf
                                    <input type="hidden" name="locale" value="{{ $hikeLocale }}">
                                    <label class="ar-sr-only" for="flag-{{ $log->id }}">{{ __('community.hikes.report_reason') }}</label>
                                    <input id="flag-{{ $log->id }}" type="text" name="reason" maxlength="500" placeholder="{{ __('community.hikes.report_reason') }}">
                                    <button type="submit" class="ar-hikes-link">{{ __('community.hikes.report_submit') }}</button>
                                </form>
                            </details>
                        @endif
                    @endauth
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Log a hike --}}
    @auth
        <button type="button" class="ar-hikes-btn" x-show="!formOpen" @click="openForm()">＋ {{ __('community.hikes.open_form') }}</button>

        <form x-ref="hikeForm" method="post" action="{{ route('routes.hikes.store', $trail) }}" enctype="multipart/form-data"
              class="ar-hike-form" x-show="formOpen" @unless ($hikeErrors->any()) x-cloak @endunless>
            @csrf
            <input type="hidden" name="locale" value="{{ $hikeLocale }}">
            <h3>{{ __('community.hikes.form_title') }}</h3>
            <p class="ar-hike-form-intro">{{ __('community.hikes.form_intro') }}</p>

            @if ($hikeErrors->any())
                <div class="ar-hikes-errors" role="alert">
                    <ul>@foreach ($hikeErrors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="ar-hike-grid">
                <div>
                    <label class="ar-hike-label" for="hike-date">{{ __('community.attributes.hiked_on') }}</label>
                    <input id="hike-date" type="date" name="hiked_on" required max="{{ now()->toDateString() }}" value="{{ old('hiked_on', now()->toDateString()) }}">
                </div>
                <fieldset class="ar-star-input">
                    <legend>{{ __('community.attributes.rating') }}</legend>
                    @for ($i = 5; $i >= 1; $i--)
                        <input type="radio" id="hike-rate-{{ $i }}" name="rating" value="{{ $i }}" @checked((int) old('rating', $myRating?->rating) === $i)>
                        <label for="hike-rate-{{ $i }}" title="{{ trans_choice('community.ratings.stars', $i, ['count' => $i]) }}"><span class="ar-sr-only">{{ trans_choice('community.ratings.stars', $i, ['count' => $i]) }}</span>★</label>
                    @endfor
                </fieldset>
            </div>

            <fieldset class="ar-chip-input">
                <legend>{{ __('community.ratings.difficulty_vote') }}</legend>
                @foreach (RouteRating::DIFFICULTIES as $level)
                    <label class="ar-chip"><input type="radio" name="difficulty" value="{{ $level }}" @checked(old('difficulty', $myRating?->difficulty) === $level)><span>{{ __("common.difficulty.{$level}") }}</span></label>
                @endforeach
            </fieldset>

            <fieldset class="ar-chip-input">
                <legend>{{ __('community.attributes.conditions') }}</legend>
                @foreach (HikeLog::CONDITIONS as $condition)
                    <label class="ar-chip"><input type="checkbox" name="conditions[]" value="{{ $condition }}" @checked(in_array($condition, $oldConditions, true))><span>{{ __("community.conditions.{$condition}") }}</span></label>
                @endforeach
            </fieldset>

            <label class="ar-hike-label" for="hike-report">{{ __('community.attributes.report') }}</label>
            <textarea id="hike-report" name="report" rows="5" maxlength="{{ \App\Http\Controllers\Community\HikeLogController::REPORT_MAX }}" placeholder="{{ __('community.hikes.report_placeholder') }}">{{ old('report') }}</textarea>

            <label class="ar-hike-label" for="hike-photos">{{ __('community.attributes.photos') }}</label>
            <input id="hike-photos" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" @change="checkPhotos($event)">
            <small class="ar-hike-help">{{ __('community.photos.help', ['max' => HikeLog::MAX_PHOTOS]) }}</small>
            <p class="ar-hikes-error" x-show="tooMany" x-cloak>{{ __('community.errors.too_many_photos', ['max' => HikeLog::MAX_PHOTOS]) }}</p>

            <label class="ar-hike-check">
                <input type="hidden" name="is_public" value="0">
                <input type="checkbox" name="is_public" value="1" @checked(old('is_public', '1') === '1')>
                <span>{{ __('community.hikes.public_label') }}</span>
            </label>
            <small class="ar-hike-help">{{ __('community.hikes.public_help') }}</small>

            <div class="ar-hike-actions">
                <button type="submit" class="ar-hikes-btn" :disabled="tooMany">{{ __('community.hikes.submit') }}</button>
                <button type="button" class="ar-hikes-link" @click="formOpen = false">{{ __('community.hikes.cancel') }}</button>
            </div>
        </form>
    @else
        <button type="button" class="ar-hikes-btn" @click="$store.auth.open('login')">🔒 {{ __('community.hikes.login') }}</button>
    @endauth

    @if ($followRegions->isNotEmpty())
        <div class="ar-hike-regions">
            <span>{{ __('community.regions.follow_intro') }}</span>
            @foreach ($followRegions as $followRegion)
                @include('community.follow-button', ['region' => $followRegion])
            @endforeach
        </div>
    @endif

    {{-- Lightbox for hike photos (list + map photo layer) --}}
    <div class="ar-v3-lightbox ar-hike-lightbox" :class="{ active: lightbox }" @click.self="close()" x-cloak role="dialog" aria-modal="true"
         aria-label="{{ __('community.photos.lightbox') }}" x-show="lightbox" x-trap="lightbox">
        <button class="ar-v3-lightbox-close" type="button" @click="close()" aria-label="{{ __('routes.lightbox_close') }}">×</button>
        <button class="ar-v3-lightbox-prev" type="button" @click.stop="step(-1)" x-show="photos.length > 1" aria-label="{{ __('routes.lightbox_prev') }}">‹</button>
        <figure>
            <img :src="current ? current.src : ''" alt="{{ __('community.photos.lightbox') }}" decoding="async">
            <figcaption x-text="current ? current.caption : ''"></figcaption>
        </figure>
        <button class="ar-v3-lightbox-next" type="button" @click.stop="step(1)" x-show="photos.length > 1" aria-label="{{ __('routes.lightbox_next') }}">›</button>
    </div>
</section>
@endif
