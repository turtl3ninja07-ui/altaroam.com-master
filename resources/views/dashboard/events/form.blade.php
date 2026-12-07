@php
    $isNew = ! $event->exists;
    $en = fn (string $field) => old("en.{$field}", $event->exists ? $event->translationFor('en', $field) : null);
@endphp
<x-dashboard.hub :title="$isNew ? __('events.dashboard.new') : $event->title" section="events" :user="$user">
    <div class="ar-section-head">
        <div>
            <a href="{{ route('dashboard.events.index') }}">← {{ __('events.dashboard.title') }}</a>
            <h1>{{ $isNew ? __('events.dashboard.new') : $event->title }}</h1>
        </div>
        @unless ($isNew)
            <div class="ar-route-actions">
                <a href="{{ lroute('events.show', $event) }}" target="_blank" rel="noopener">{{ $event->isPublic() ? __('dashboard.routes.view') : __('events.dashboard.preview') }} ↗</a>
                <a href="{{ route('dashboard.events.registrations', $event->id) }}">{{ __('events.dashboard.registrations') }}</a>
            </div>
        @endunless
    </div>

    <form method="post" action="{{ $isNew ? route('dashboard.events.store') : route('dashboard.events.update', $event->id) }}" class="ar-route-form">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        <div class="ar-form-grid">
            <div class="ar-span-2">
                <label for="ev-title">{{ __('events.dashboard.attributes.title') }} *</label>
                <input id="ev-title" type="text" name="title" value="{{ old('title', $event->title) }}" required maxlength="255">
            </div>
            <div>
                <label for="ev-type">{{ __('events.dashboard.attributes.type') }} *</label>
                <select id="ev-type" name="type">
                    @foreach (\App\Models\Event::TYPES as $t)
                        <option value="{{ $t }}" @selected(old('type', $event->type) === $t)>{{ __('events.types.'.$t) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ev-status">{{ __('events.dashboard.attributes.status') }} *</label>
                <select id="ev-status" name="status">
                    @foreach (\App\Models\Event::STATUSES as $s)
                        <option value="{{ $s }}" @selected(old('status', $event->status) === $s)>{{ __('events.statuses.'.$s) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ar-span-2">
                <label for="ev-org">{{ __('events.dashboard.attributes.organization_id') }}{{ $user->canModerate() ? '' : ' *' }}</label>
                <select id="ev-org" name="organization_id">
                    @if ($user->canModerate())<option value="">AltaRoam</option>@endif
                    @foreach ($organizations as $id => $name)
                        <option value="{{ $id }}" @selected((string) old('organization_id', $event->organization_id) === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ev-start">{{ __('events.dashboard.attributes.starts_at') }} *</label>
                <input id="ev-start" type="datetime-local" name="starts_at" value="{{ old('starts_at', $local($event->starts_at)) }}" required>
            </div>
            <div>
                <label for="ev-end">{{ __('events.dashboard.attributes.ends_at') }}</label>
                <input id="ev-end" type="datetime-local" name="ends_at" value="{{ old('ends_at', $local($event->ends_at)) }}">
            </div>
            <div>
                <label for="ev-capacity">{{ __('events.dashboard.attributes.capacity') }}</label>
                <input id="ev-capacity" type="number" min="1" max="2000" name="capacity" value="{{ old('capacity', $event->capacity) }}">
                <small class="ar-help">{{ __('events.dashboard.capacity_help') }}</small>
            </div>
            <div>
                <label for="ev-contact">{{ __('events.dashboard.attributes.contact_email') }}</label>
                <input id="ev-contact" type="email" name="contact_email" value="{{ old('contact_email', $event->contact_email) }}">
            </div>
            <div class="ar-span-2">
                <label for="ev-route">{{ __('events.dashboard.attributes.route_id') }}</label>
                <select id="ev-route" name="route_id">
                    <option value="">—</option>
                    @foreach ($routes as $id => $name)
                        <option value="{{ $id }}" @selected((string) old('route_id', $event->route_id) === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ev-region">{{ __('events.dashboard.attributes.route_region_id') }}</label>
                <select id="ev-region" name="route_region_id">
                    <option value="">{{ __('events.dashboard.region_auto') }}</option>
                    @foreach ($regions as $id => $name)
                        <option value="{{ $id }}" @selected((string) old('route_region_id', $event->route_region_id) === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="ev-meeting">{{ __('events.dashboard.attributes.meeting_point') }}</label>
                <input id="ev-meeting" type="text" name="meeting_point" value="{{ old('meeting_point', $event->meeting_point) }}" maxlength="255">
            </div>
            <div>
                <label for="ev-lat">{{ __('events.dashboard.attributes.latitude') }}</label>
                <input id="ev-lat" type="number" step="any" name="latitude" value="{{ old('latitude', $event->latitude) }}" placeholder="39.0742">
            </div>
            <div>
                <label for="ev-lng">{{ __('events.dashboard.attributes.longitude') }}</label>
                <input id="ev-lng" type="number" step="any" name="longitude" value="{{ old('longitude', $event->longitude) }}" placeholder="21.8243">
            </div>
        </div>

        <label for="ev-excerpt">{{ __('events.dashboard.attributes.excerpt') }}</label>
        <textarea id="ev-excerpt" name="excerpt" rows="2" maxlength="500">{{ old('excerpt', $event->excerpt) }}</textarea>

        <label for="ev-body">{{ __('events.dashboard.attributes.body') }}</label>
        <textarea id="ev-body" name="body" rows="8">{{ old('body', $event->body) }}</textarea>
        <small class="ar-help">{{ __('events.dashboard.body_help') }}</small>

        <details class="ar-form-subhead" @if ($errors->has('en.*')) open @endif>
            <summary>{{ __('events.dashboard.english') }}</summary>
            <label for="ev-en-title">{{ __('events.dashboard.attributes.title') }} (EN)</label>
            <input id="ev-en-title" type="text" name="en[title]" value="{{ $en('title') }}" lang="en" maxlength="255">
            <label for="ev-en-meeting">{{ __('events.dashboard.attributes.meeting_point') }} (EN)</label>
            <input id="ev-en-meeting" type="text" name="en[meeting_point]" value="{{ $en('meeting_point') }}" lang="en" maxlength="255">
            <label for="ev-en-excerpt">{{ __('events.dashboard.attributes.excerpt') }} (EN)</label>
            <textarea id="ev-en-excerpt" name="en[excerpt]" rows="2" lang="en" maxlength="500">{{ $en('excerpt') }}</textarea>
            <label for="ev-en-body">{{ __('events.dashboard.attributes.body') }} (EN)</label>
            <textarea id="ev-en-body" name="en[body]" rows="6" lang="en">{{ $en('body') }}</textarea>
        </details>

        <div class="ar-route-actions">
            <button type="submit" class="ar-btn">{{ __('events.dashboard.save') }}</button>
        </div>
    </form>

    @unless ($isNew)
        <form method="post" action="{{ route('dashboard.events.destroy', $event->id) }}" class="ar-danger-zone" x-data @submit="if (! confirm(@js(__('events.dashboard.confirm_delete')))) $event.preventDefault()">
            @csrf
            @method('DELETE')
            <button type="submit">{{ __('events.dashboard.delete') }}</button>
        </form>
    @endunless
</x-dashboard.hub>
