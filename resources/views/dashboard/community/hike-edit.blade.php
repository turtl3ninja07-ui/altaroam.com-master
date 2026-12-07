@use('App\Models\HikeLog')
@use('App\Models\RouteRating')
@use('App\Support\Community\Img')
@php
    $route = $log->route;
    $conditions = (array) old('conditions', $log->conditions ?? []);
    $isPublic = old('is_public', $log->is_public ? '1' : '0') === '1';
@endphp
<x-dashboard.hub :title="__('community.dashboard.edit_title')" section="hikes" :user="$user">
    <div class="ar-hub-hero">
        <div>
            <span class="ar-kicker">{{ __('community.dashboard.kicker') }}</span>
            <h1>{{ $route?->tr('title') }}</h1>
            <p class="ar-dashboard-subtitle">
                @if ($log->moderation_status === 'reported')
                    {{ __('community.dashboard.reported_notice') }}
                @elseif ($log->moderation_status === 'rejected')
                    {{ __('community.dashboard.rejected_notice') }}
                @else
                    {{ __('community.dashboard.edit_subtitle') }}
                @endif
            </p>
        </div>
        <div class="ar-hub-hero-actions">
            <a class="ar-btn" href="{{ route('dashboard.hikes.index') }}">← {{ __('community.dashboard.back') }}</a>
        </div>
    </div>

    <form method="post" action="{{ route('dashboard.hikes.update', $log) }}" enctype="multipart/form-data" class="ar-hub-card ar-hike-edit">
        @csrf
        @method('PUT')

        <label class="ar-hike-label" for="hike-date">{{ __('community.attributes.hiked_on') }}</label>
        <input id="hike-date" type="date" name="hiked_on" required max="{{ now()->toDateString() }}" value="{{ old('hiked_on', $log->hiked_on->toDateString()) }}">

        <fieldset class="ar-star-input">
            <legend>{{ __('community.attributes.rating') }}</legend>
            @for ($i = 5; $i >= 1; $i--)
                <input type="radio" id="edit-rate-{{ $i }}" name="rating" value="{{ $i }}" @checked((int) old('rating', $rating?->rating) === $i)>
                <label for="edit-rate-{{ $i }}" title="{{ trans_choice('community.ratings.stars', $i, ['count' => $i]) }}"><span class="ar-sr-only">{{ trans_choice('community.ratings.stars', $i, ['count' => $i]) }}</span>★</label>
            @endfor
        </fieldset>

        <fieldset class="ar-chip-input">
            <legend>{{ __('community.ratings.difficulty_vote') }}</legend>
            @foreach (RouteRating::DIFFICULTIES as $level)
                <label class="ar-chip"><input type="radio" name="difficulty" value="{{ $level }}" @checked(old('difficulty', $rating?->difficulty) === $level)><span>{{ __("common.difficulty.{$level}") }}</span></label>
            @endforeach
        </fieldset>

        <fieldset class="ar-chip-input">
            <legend>{{ __('community.attributes.conditions') }}</legend>
            @foreach (HikeLog::CONDITIONS as $condition)
                <label class="ar-chip"><input type="checkbox" name="conditions[]" value="{{ $condition }}" @checked(in_array($condition, $conditions, true))><span>{{ __("community.conditions.{$condition}") }}</span></label>
            @endforeach
        </fieldset>

        <label class="ar-hike-label" for="hike-report">{{ __('community.attributes.report') }}</label>
        <textarea id="hike-report" name="report" rows="6" maxlength="{{ \App\Http\Controllers\Community\HikeLogController::REPORT_MAX }}">{{ old('report', $log->report) }}</textarea>

        @if ($log->photos->isNotEmpty())
            <span class="ar-hike-label">{{ __('community.attributes.photos') }}</span>
            @if ($trackKm > 0)
                <p class="ar-hike-help">{{ __('community.dashboard.place_help', ['km' => $trackKm]) }}</p>
            @endif
            <div x-data="arHikePlace(@js($trackPoints))">
            @if ($trackKm > 0 && $trackPoints)
                <div class="ar-hike-place-map">
                    <p class="ar-hike-help" x-show="!selected">{{ __('community.dashboard.place_map_help') }}</p>
                    <p class="ar-hike-help ar-hike-place-active" x-show="selected" x-cloak>{{ __('community.dashboard.place_map_active') }}</p>
                    <x-site.map :url="route('routes.map', $route)" map-id="hike-place" :pick="true" :profile="false" height="320px" :label="__('community.dashboard.place_map_label')" />
                </div>
            @endif
            <div class="ar-hike-edit-photos">
                @foreach ($log->photos as $photo)
                    <div class="ar-hike-edit-photo">
                        <img src="{{ Img::media($photo->media, 'medium') ?? Img::media($photo->media) }}" alt="" loading="lazy">
                        @if ($trackKm > 0)
                            <label for="place-{{ $photo->id }}">{{ __('community.dashboard.place_label') }}</label>
                            <input id="place-{{ $photo->id }}" type="number" name="place[{{ $photo->id }}]" min="0" max="{{ $trackKm }}" step="0.1"
                                   value="{{ old("place.{$photo->id}", $photoKm[$photo->id] ?? '') }}" inputmode="decimal">
                            @if ($trackPoints)
                                <button type="button" class="ar-hikes-link ar-hike-place-btn" :class="{ 'is-active': selected === {{ $photo->id }} }"
                                        @click="choose({{ $photo->id }})" x-cloak>📍 {{ __('community.dashboard.place_on_map') }}</button>
                            @endif
                        @endif
                        <small>
                            @if ($photo->location_source === 'exif')
                                📍 {{ __('community.dashboard.placed_exif') }}
                            @elseif ($photo->location_source === 'manual')
                                📍 {{ __('community.dashboard.placed_manual') }}
                            @else
                                {{ __('community.dashboard.not_placed') }}
                            @endif
                        </small>
                        <label class="ar-hike-check"><input type="checkbox" name="remove[]" value="{{ $photo->id }}"> <span>{{ __('community.dashboard.remove_photo') }}</span></label>
                    </div>
                @endforeach
            </div>
            </div>
        @endif

        @if ($log->photos->count() < HikeLog::MAX_PHOTOS)
            <label class="ar-hike-label" for="hike-photos">{{ __('community.dashboard.add_photos') }}</label>
            <input id="hike-photos" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp">
            <small class="ar-hike-help">{{ __('community.photos.help', ['max' => HikeLog::MAX_PHOTOS]) }}</small>
        @endif

        <label class="ar-hike-check">
            <input type="hidden" name="is_public" value="0">
            <input type="checkbox" name="is_public" value="1" @checked($isPublic)>
            <span>{{ __('community.hikes.public_label') }}</span>
        </label>
        <small class="ar-hike-help">{{ __('community.hikes.public_help') }}</small>

        <button type="submit" class="ar-hikes-btn">{{ __('community.dashboard.save') }}</button>
    </form>

    <form method="post" action="{{ route('dashboard.hikes.destroy', $log) }}" class="ar-hike-delete" onsubmit="return confirm(@js(__('community.dashboard.delete_confirm')))">
        @csrf
        @method('DELETE')
        <button type="submit" class="ar-hikes-link">{{ __('community.dashboard.delete') }}</button>
    </form>
</x-dashboard.hub>
