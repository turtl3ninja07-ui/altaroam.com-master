{{-- "Share my hike" side card on the route page: creates a plan (App\Http\Controllers\Safety\HikePlanController@store) --}}
@if ($trail->status === 'published' && \Illuminate\Support\Facades\Route::has('hike.store'))
    @php
        $hikeErrors = $errors->getBag('hike');
        $hikeNow = now(\App\Models\HikePlan::TIMEZONE);
        $hikeStart = $hikeNow->copy()->addMinutes(30 - $hikeNow->minute % 30)->second(0);
        $hikeHours = $trail->duration_minutes ? (int) ceil($trail->duration_minutes / 60) + 2 : 6;
        $hikeReturn = $hikeStart->copy()->addHours(min(max($hikeHours, 2), 24 * \App\Models\HikePlan::MAX_DURATION_DAYS));
        $hikeField = fn (string $name) => $hikeErrors->has($name) ? 'aria-invalid=true aria-describedby=hike_'.$name.'_error' : '';
    @endphp
    <div id="share-hike" class="ar-v3-side-card ar-hike-card" x-data="{ open: @js($hikeErrors->isNotEmpty()) }">
        <span class="ar-v3-authority-kicker">🛟 {{ __('safety.hike.kicker') }}</span>
        <h3>{{ __('safety.hike.title') }}</h3>
        <p class="ar-hike-intro">{{ __('safety.hike.intro') }}</p>

        <button type="button" class="ar-hike-open" x-show="!open" @click="open = true; $nextTick(() => $refs.start.focus())" aria-controls="ar-hike-form">
            {{ __('safety.hike.open') }}
        </button>

        <form id="ar-hike-form" method="POST" action="{{ route('hike.store', $trail) }}" class="ar-hike-form" x-show="open" @if ($hikeErrors->isEmpty()) x-cloak @endif>
            @csrf
            <input type="hidden" name="locale" value="{{ app()->getLocale() }}">

            <label for="hike_starts_at">{{ __('safety.hike.starts_at') }}</label>
            <input id="hike_starts_at" x-ref="start" type="datetime-local" name="starts_at" required {!! $hikeField('starts_at') !!}
                   value="{{ old('starts_at', $hikeStart->format('Y-m-d\TH:i')) }}">
            @if ($hikeErrors->has('starts_at'))<p class="ar-hike-error" id="hike_starts_at_error" role="alert">{{ $hikeErrors->first('starts_at') }}</p>@endif

            <label for="hike_expected_return_at">{{ __('safety.hike.expected_return_at') }}</label>
            <input id="hike_expected_return_at" type="datetime-local" name="expected_return_at" required {!! $hikeField('expected_return_at') !!}
                   value="{{ old('expected_return_at', $hikeReturn->format('Y-m-d\TH:i')) }}">
            @if ($hikeErrors->has('expected_return_at'))<p class="ar-hike-error" id="hike_expected_return_at_error" role="alert">{{ $hikeErrors->first('expected_return_at') }}</p>@endif
            <small class="ar-hike-hint">{{ __('safety.hike.times_hint') }}</small>

            <label for="hike_group_size">{{ __('safety.hike.group_size') }}</label>
            <input id="hike_group_size" type="number" name="group_size" min="1" max="99" required {!! $hikeField('group_size') !!}
                   value="{{ old('group_size', 1) }}">
            @if ($hikeErrors->has('group_size'))<p class="ar-hike-error" id="hike_group_size_error" role="alert">{{ $hikeErrors->first('group_size') }}</p>@endif

            <label for="hike_contact_name">{{ __('safety.hike.contact_name') }}</label>
            <input id="hike_contact_name" type="text" name="contact_name" maxlength="100" autocomplete="given-name" {!! $hikeField('contact_name') !!}
                   value="{{ old('contact_name', auth()->user()?->display_name) }}">

            <label for="hike_notes">{{ __('safety.hike.notes') }}</label>
            <textarea id="hike_notes" name="notes" rows="3" maxlength="1000" placeholder="{{ __('safety.hike.notes_placeholder') }}" {!! $hikeField('notes') !!}>{{ old('notes') }}</textarea>
            @if ($hikeErrors->has('notes'))<p class="ar-hike-error" id="hike_notes_error" role="alert">{{ $hikeErrors->first('notes') }}</p>@endif

            <p class="ar-hike-privacy">{{ __('safety.hike.privacy') }}</p>

            <div class="ar-hike-actions">
                <button type="submit" class="ar-hike-submit">{{ __('safety.hike.submit') }}</button>
                <button type="button" class="ar-hike-cancel" @click="open = false">{{ __('safety.hike.cancel') }}</button>
            </div>
        </form>
    </div>
@endif
