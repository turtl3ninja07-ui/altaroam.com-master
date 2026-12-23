@php
    use App\Support\Dashboard\RouteForm;
    use App\Support\Community\Img;
    $editing = (bool) $route;
    $v = fn (string $key, $default = null) => old($key, $values[$key] ?? $default);
    $galleryItems = collect((array) old('gallery', $values['gallery'] ?? []))
        ->map(fn ($key) => ['key' => (string) $key, 'url' => $galleryPreview[$key] ?? (str_starts_with((string) $key, 'http') ? $key : null)])
        ->filter(fn ($g) => $g['url'])->values();
    $stages = collect((array) old('stages', $values['stages'] ?? []))->values();
    $timeline = collect((array) old('timeline', $values['timeline'] ?? []))->values();
    $certifications = collect((array) old('certifications', $values['certifications'] ?? []))->values();
    $partners = array_map('intval', (array) old('partners', $values['partners'] ?? []));
    $quality = (array) old('data_quality', $values['data_quality'] ?? []);
    $lock = ! $canModerate;
    $config = [
        'routeId' => $route?->id,
        'activity' => $v('activity', 'hiking'),
        'source' => $v('source', 'community'),
        'format' => $v('format', 'single'),
        'gallery' => $galleryItems,
        'stages' => $stages,
        'timeline' => $timeline,
        'certifications' => $certifications,
        'maxGallery' => RouteForm::MAX_GALLERY,
        'autosaveUrl' => route('dashboard.routes.autosave'),
        'mediaUrl' => route('dashboard.media.store'),
        'stageGpxUrl' => route('dashboard.stage-gpx.store'),
        'wikilocUrl' => route('dashboard.import.wikiloc'),
        'messages' => [
            'imageError' => __('dashboard.errors.image_invalid'),
            'gpxError' => __('dashboard.errors.gpx_invalid'),
            'wikiLoading' => __('dashboard.wikiloc.loading'),
            'wikiError' => __('dashboard.wikiloc.errors.description_not_found'),
        ],
    ];
    $tabs = ['basics', 'details', 'media', 'passport', 'stages', 'english'];
@endphp
<x-dashboard.hub :title="$editing ? __('dashboard.form.edit_title') : __('dashboard.form.add_title')" :section="$editing ? 'edit-route' : 'add-route'" :user="$user">
    <form method="post" enctype="multipart/form-data" class="ar-route-form"
          action="{{ $editing ? route('dashboard.routes.update', $route->id) : route('dashboard.routes.store') }}"
          x-data="arRouteForm(@js($config))">
        @csrf
        @if ($editing) @method('PUT') @else <input type="hidden" name="autosave_route_id" :value="routeId"> @endif
        <input type="hidden" name="gallery_present" value="1">
        <input type="hidden" name="stages_present" value="1">
        @if ($canModerate)<input type="hidden" name="authority_present" value="1">@endif

        <div class="ar-section-head">
            <div>
                <span class="ar-kicker">Routes CMS</span>
                <h1>{{ $editing ? __('dashboard.form.edit_title') : __('dashboard.form.add_title') }}</h1>
                <p class="ar-dashboard-subtitle">
                    @if ($editing)
                        <span class="ar-status-chip status-{{ $route->status }}">{{ __("dashboard.state.{$route->status}") }}</span>
                        @if ($route->status === 'published')<a href="{{ lroute('routes.show', $route) }}" target="_blank" rel="noopener">{{ __('dashboard.routes.view') }} ↗</a>@endif
                    @endif
                    {{ $canModerate ? __('dashboard.form.moderator_note') : __('dashboard.form.review_note') }}
                </p>
            </div>
            <button type="submit" class="ar-hero-cta">{{ $editing ? __('dashboard.form.submit_edit') : __('dashboard.form.submit_add') }}</button>
        </div>

        <div class="ar-autosave-box" aria-live="polite">
            <span>💾 {{ __('dashboard.autosave.active') }}</span>
            <strong x-show="saveState === 'saving'" x-cloak>{{ __('dashboard.autosave.saving') }}</strong>
            <strong x-show="saveState === 'saved'" x-cloak x-text="@js(__('dashboard.autosave.saved', ['time' => '__T__'])).replace('__T__', savedAt)"></strong>
            <strong class="is-error" x-show="saveState === 'error'" x-cloak>{{ __('dashboard.autosave.error') }}</strong>
        </div>
        @if ($restored)
            <div class="ar-alert ar-info">{{ __('dashboard.autosave.restored') }}</div>
        @endif

        <div class="ar-tabs" role="tablist">
            @foreach ($tabs as $tab)
                <button type="button" role="tab" :class="{ 'active': tab === '{{ $tab }}' }" :aria-selected="tab === '{{ $tab }}'" @click="tab = '{{ $tab }}'">{{ __("dashboard.form.tabs.{$tab}") }}</button>
            @endforeach
        </div>

        {{-- 1. Basics --}}
        <div class="ar-tab-panel" x-show="tab === 'basics'">
            <div class="arwiv9-box">
                <label for="ar-wikiloc">{{ __('dashboard.wikiloc.label') }}</label>
                <div class="arwiv9-row">
                    <input id="ar-wikiloc" type="url" x-model="wikiUrl" placeholder="https://www.wikiloc.com/hiking-trails/..." @keydown.enter.prevent="importWikiloc()">
                    <button type="button" class="ar-btn" @click="importWikiloc()" :disabled="wikiState === 'loading'">{{ __('dashboard.wikiloc.button') }}</button>
                </div>
                <div class="arwiv9-status" :class="wikiState" x-text="wikiMessage || @js(__('dashboard.wikiloc.help'))"></div>
            </div>

            <label for="f-title">{{ __('dashboard.fields.title') }} *</label>
            <input id="f-title" type="text" name="title" value="{{ $v('title') }}" required maxlength="200">

            <div class="ar-form-grid">
                <div>
                    <label for="f-location">{{ __('dashboard.fields.location') }}</label>
                    <input id="f-location" type="text" name="location" value="{{ $v('location') }}">
                </div>
                <div>
                    <label>{{ __('dashboard.fields.activity') }}</label>
                    <input type="hidden" name="activity" :value="activity">
                    <div class="ar-custom-select ar-activity-picker" @click.outside="activityOpen = false">
                        <button type="button" class="ar-select-trigger" @click="activityOpen = !activityOpen" :aria-expanded="activityOpen">
                            @foreach (RouteForm::ACTIVITIES as $slug => $icon)
                                <span class="ar-select-current" x-show="activity === '{{ $slug }}'"><span class="ar-select-icon">{{ $icon }}</span><span>{{ __("dashboard.activities.{$slug}") }}</span></span>
                            @endforeach
                            <span class="ar-select-chevron">⌄</span>
                        </button>
                        <div class="ar-select-menu" x-show="activityOpen" x-cloak x-transition>
                            @foreach (RouteForm::ACTIVITIES as $slug => $icon)
                                <button type="button" class="ar-select-option" :class="{ 'is-selected': activity === '{{ $slug }}' }" @click="pickActivity('{{ $slug }}')"><span>{{ $icon }}</span><strong>{{ __("dashboard.activities.{$slug}") }}</strong></button>
                            @endforeach
                        </div>
                    </div>
                    <small class="ar-help">{{ __('dashboard.fields.activity_help') }}</small>
                </div>
            </div>

            <div class="ar-form-grid ar-grid-4">
                <div><label for="f-distance">{{ __('dashboard.fields.distance') }}</label><input id="f-distance" type="text" name="distance" value="{{ $v('distance') }}" placeholder="{{ __('dashboard.placeholders.distance') }}"></div>
                <div><label for="f-duration">{{ __('dashboard.fields.duration') }}</label><input id="f-duration" type="text" name="duration" value="{{ $v('duration') }}" placeholder="{{ __('dashboard.placeholders.duration') }}"></div>
                <div><label for="f-elevation">{{ __('dashboard.fields.elevation') }}</label><input id="f-elevation" type="text" name="elevation" value="{{ $v('elevation') }}" placeholder="{{ __('dashboard.placeholders.elevation') }}"></div>
                <div>
                    <label for="f-difficulty">{{ __('dashboard.fields.difficulty') }}</label>
                    <select id="f-difficulty" name="difficulty">
                        <option value="">—</option>
                        @foreach (RouteForm::DIFFICULTIES as $d)
                            <option value="{{ $d }}" @selected($v('difficulty') === $d)>{{ __("dashboard.difficulty.{$d}") }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <label for="f-overview">{{ __('dashboard.fields.overview') }}</label>
            <textarea id="f-overview" name="overview" rows="4">{{ $v('overview') }}</textarea>

            <label for="f-description">{{ __('dashboard.fields.description') }}</label>
            <textarea id="f-description" name="description" rows="10">{{ $v('description') }}</textarea>
        </div>

        {{-- 2. Details --}}
        <div class="ar-tab-panel" x-show="tab === 'details'" x-cloak>
            <div class="ar-form-grid">
                <div><label for="f-season">{{ __('dashboard.fields.season') }}</label><input id="f-season" type="text" name="season" value="{{ $v('season') }}" placeholder="{{ __('dashboard.placeholders.season') }}"></div>
                <div><label for="f-route-type">{{ __('dashboard.fields.route_type') }}</label><input id="f-route-type" type="text" name="route_type" value="{{ $v('route_type') }}" placeholder="{{ __('dashboard.placeholders.route_type') }}"></div>
                <div><label for="f-suitable">{{ __('dashboard.fields.suitable_for') }}</label><input id="f-suitable" type="text" name="suitable_for" value="{{ $v('suitable_for') }}"></div>
                <div><label for="f-maxalt">{{ __('dashboard.fields.max_altitude') }}</label><input id="f-maxalt" type="number" name="max_altitude_m" value="{{ $v('max_altitude_m') }}" min="-500" max="9000"></div>
                <div><label for="f-start">{{ __('dashboard.fields.start_point') }}</label><input id="f-start" type="text" name="start_point" value="{{ $v('start_point') }}" placeholder="lat, lon"></div>
                <div><label for="f-end">{{ __('dashboard.fields.end_point') }}</label><input id="f-end" type="text" name="end_point" value="{{ $v('end_point') }}" placeholder="lat, lon"></div>
            </div>
            <label for="f-highlights">{{ __('dashboard.fields.highlights') }}</label>
            <textarea id="f-highlights" name="highlights" rows="5" placeholder="{{ __('dashboard.placeholders.one_per_line') }}">{{ $v('highlights') }}</textarea>
            <label for="f-tips">{{ __('dashboard.fields.tips') }}</label>
            <textarea id="f-tips" name="tips" rows="5">{{ $v('tips') }}</textarea>
            <label for="f-attention">{{ __('dashboard.fields.attention') }}</label>
            <textarea id="f-attention" name="attention" rows="4">{{ $v('attention') }}</textarea>
            <label for="f-social">{{ __('dashboard.fields.social_links') }}</label>
            <textarea id="f-social" name="social_links" rows="4" placeholder="{{ __('dashboard.placeholders.social_links') }}">{{ $v('social_links') }}</textarea>
        </div>

        {{-- 3. Media & map --}}
        <div class="ar-tab-panel" x-show="tab === 'media'" x-cloak>
            <div class="ar-form-grid">
                <div>
                    <label for="f-featured">{{ __('dashboard.fields.featured_image') }}</label>
                    @if ($route?->thumbnail)
                        <div class="ar-current-image"><img src="{{ Img::media($route->thumbnail, 'medium') }}" alt=""><label class="ar-check"><input type="checkbox" name="remove_featured" value="1"> {{ __('dashboard.form.remove_image') }}</label></div>
                    @endif
                    <input id="f-featured" type="file" name="featured_image" accept="image/jpeg,image/png,image/webp">
                    <small class="ar-help">{{ __('dashboard.form.image_rules') }}</small>
                </div>
                <div>
                    <label for="f-gpx">{{ __('dashboard.fields.gpx') }}</label>
                    @if ($route?->gpx)
                        <p class="ar-help">{{ __('dashboard.form.gpx_current', ['name' => $route->gpx->original_name ?: basename($route->gpx->path)]) }}
                            @if ($route->gpx->min_ele !== null) · {{ $route->gpx->min_ele }}–{{ $route->gpx->max_ele }} m @endif</p>
                    @endif
                    <input id="f-gpx" type="file" name="gpx_file" accept=".gpx,application/gpx+xml">
                    <small class="ar-help">{{ __('dashboard.form.gpx_rules') }}</small>
                </div>
            </div>

            <label for="f-embed">{{ __('dashboard.fields.embed_map') }}</label>
            <textarea id="f-embed" name="embed_map" rows="2" placeholder="https://www.wikiloc.com/hiking-trails/xxxxx-205933942">{{ $v('embed_map') }}</textarea>

            <label>{{ __('dashboard.fields.gallery') }}</label>
            <div class="ar-gallery-manager">
                <template x-for="(img, i) in gallery" :key="img.key">
                    <figure class="ar-gallery-thumb">
                        <img :src="img.url" alt="">
                        <input type="hidden" name="gallery[]" :value="img.key">
                        <div class="ar-thumb-actions">
                            <button type="button" @click="moveImage(i, -1)" :disabled="i === 0" aria-label="{{ __('dashboard.form.move_up') }}">←</button>
                            <button type="button" @click="moveImage(i, 1)" :disabled="i === gallery.length - 1" aria-label="{{ __('dashboard.form.move_down') }}">→</button>
                            <button type="button" class="is-danger" @click="removeImage(i)" aria-label="{{ __('dashboard.form.remove') }}">✕</button>
                        </div>
                    </figure>
                </template>
                <label class="ar-gallery-add" x-show="gallery.length < {{ RouteForm::MAX_GALLERY }}">
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addImages($event)">
                    <span x-show="!uploading">＋ {{ __('dashboard.form.add_photos') }}</span>
                    <span x-show="uploading" x-cloak>{{ __('dashboard.form.uploading') }}</span>
                </label>
            </div>
            <small class="ar-help">{{ __('dashboard.form.gallery_help', ['max' => RouteForm::MAX_GALLERY]) }}</small>
        </div>

        {{-- 4. Trail Passport --}}
        <div class="ar-tab-panel" x-show="tab === 'passport'" x-cloak>
            @include('dashboard.routes.partials.passport')
        </div>

        {{-- 5. Multi-day --}}
        <div class="ar-tab-panel" x-show="tab === 'stages'" x-cloak>
            @include('dashboard.routes.partials.stages')
        </div>

        {{-- 6. English --}}
        <div class="ar-tab-panel" x-show="tab === 'english'" x-cloak>
            <p class="ar-dashboard-subtitle">{{ __('dashboard.form.english_help') }}</p>
            @foreach (RouteForm::TRANSLATABLE as $field)
                @continue($field === 'trail_warning' && ! $canModerate)
                @php $long = in_array($field, ['overview', 'description', 'highlights', 'tips', 'attention', 'trail_warning'], true); $value = old("en.{$field}", $values['en'][$field] ?? null); @endphp
                <label for="en-{{ $field }}">{{ __("dashboard.fields.{$field}") }} <em class="ar-lang">EN</em></label>
                @if ($long)
                    <textarea id="en-{{ $field }}" name="en[{{ $field }}]" rows="{{ $field === 'description' ? 8 : 4 }}" lang="en">{{ $value }}</textarea>
                @else
                    <input id="en-{{ $field }}" type="text" name="en[{{ $field }}]" value="{{ $value }}" lang="en">
                @endif
            @endforeach
        </div>

        <div class="ar-form-footer">
            <button type="submit">{{ $editing ? __('dashboard.form.submit_edit') : __('dashboard.form.submit_add') }}</button>
            <span>{{ $canModerate ? __('dashboard.form.moderator_note') : __('dashboard.form.review_note') }}</span>
        </div>
    </form>
</x-dashboard.hub>
