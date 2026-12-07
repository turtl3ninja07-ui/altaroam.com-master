@php
    use App\Support\Dashboard\OrganizationForm;
    use App\Support\Community\Ecosystem;
    use App\Support\Community\Img;
    $o = $organization;
    $v = fn (string $key, $default = null) => old($key, $o->{$key} ?? $default);
    $tabs = ['media', 'identity', 'content', 'social', 'stats', 'extra', 'visibility', 'english', 'members', 'trails'];
    $config = [
        'tab' => 'media',
        'tabs' => $tabs,
        'title' => $v('title'),
        'slug' => $v('slug', ''),
        'blocks' => $blocks,
        'gallery' => $gallery,
        'maxGallery' => OrganizationForm::MAX_GALLERY,
        'mediaUrl' => $exists ? route('ecosystem.dashboard.media', $o->id) : null,
        'messages' => ['imageError' => __('dashboard.errors.image_invalid')],
    ];
    $typeId = (int) old('type_id', $o->types->first()?->id);
    $categoryId = (int) old('category_id', $o->categories->first()?->id);
    $roleLabel = $isPlatform ? 'Platform Admin' : Ecosystem::roleName($role);
    $blockLabels = ['highlights' => 'Highlights', 'projects' => 'Projects', 'timeline' => 'Timeline', 'achievements' => 'Achievements'];
@endphp
<x-dashboard.eco-shell :title="$exists ? $o->title : __('dashboard.eco.new_profile')" :profiles="$profiles" :is-platform="$isPlatform" :current="$exists ? $o : null">
    <div x-data="ecoProfileForm(@js($config))">
        {{-- Organization Workspace --}}
        <div class="ar-eco-workspace">
            <div>
                <span class="ar-kicker">Organization Workspace</span>
                <h1>{{ $exists ? $o->title : __('dashboard.eco.new_profile') }}</h1>
                <p class="ar-dashboard-subtitle">
                    @if ($exists)<span class="ar-status-chip status-{{ $o->dashboard_status ?: 'draft' }}">{{ __('dashboard.eco.status.'.($o->dashboard_status ?: 'draft')) }}</span>@endif
                    {{ __('dashboard.eco.your_role') }}: <strong>{{ $roleLabel }}</strong>
                </p>
            </div>
            @if ($stats)
                <div class="ar-eco-stats">
                    <span><strong>{{ $stats['routes'] }}</strong>{{ __('dashboard.eco.stat_routes') }}</span>
                    <span><strong>{{ $stats['guides'] }}</strong>{{ __('dashboard.eco.stat_guides') }}</span>
                    <span><strong>{{ $stats['members'] }}</strong>{{ __('dashboard.eco.stat_members') }}</span>
                </div>
            @endif
        </div>

        {{-- Action bar --}}
        <div class="ar-eco-actionbar">
            @if ($previewUrl)<a class="ar-btn ar-btn-ghost" href="{{ $previewUrl }}" target="_blank" rel="noopener">↗ {{ __('dashboard.eco.preview') }}</a>@endif
            @if ($canStatus)
                <button type="submit" form="eco-form" name="action" value="draft" class="ar-btn ar-btn-ghost">{{ __('dashboard.eco.save_draft') }}</button>
                @if ($isPlatform)<button type="submit" form="eco-form" name="action" value="demo" class="ar-btn ar-btn-ghost">{{ __('dashboard.eco.save_demo') }}</button>@endif
                @if ($exists)<button type="submit" form="eco-form" name="action" value="hide" class="ar-btn ar-btn-ghost" onclick="return confirm(@js(__('dashboard.eco.confirm_hide')))">{{ __('dashboard.eco.hide') }}</button>@endif
            @endif
            <button type="submit" form="eco-form" name="action" value="save" class="ar-hero-cta">{{ $canStatus ? __('dashboard.eco.save_publish') : __('dashboard.eco.save') }}</button>
        </div>
        @unless ($canStatus)
            <p class="ar-help">{{ __('dashboard.eco.content_only') }}</p>
        @endunless

        <div class="ar-tabs" role="tablist">
            @foreach ($tabs as $tab)
                @continue(in_array($tab, ['members', 'trails'], true) && ! $exists)
                <button type="button" role="tab" :class="{ 'active': tab === '{{ $tab }}' }" @click="tab = '{{ $tab }}'; history.replaceState(null, '', '#{{ $tab }}')">
                    {{ $tab === 'trails' ? __('stewardship.tab') : __("dashboard.eco.tabs.{$tab}") }}
                    @if ($tab === 'members' && $pendingCount)<em class="ar-badge">{{ $pendingCount }}</em>@endif
                </button>
            @endforeach
        </div>

        <form id="eco-form" method="post" enctype="multipart/form-data" class="ar-route-form"
              action="{{ $exists ? route('ecosystem.dashboard.update', $o->id) : route('ecosystem.dashboard.store') }}">
            @csrf
            @if ($exists) @method('PUT') @endif
            <input type="hidden" name="gallery_present" value="1">

            {{-- Media --}}
            <div class="ar-tab-panel" x-show="tab === 'media'">
                <div class="ar-media-grid">
                    @foreach (OrganizationForm::IMAGES as $image)
                        <div class="ar-media-slot">
                            <label for="img-{{ $image }}">{{ __("dashboard.eco.images.{$image}") }}</label>
                            @if ($images[$image])
                                <img src="{{ $images[$image] }}" alt="">
                                <label class="ar-check"><input type="checkbox" name="remove_{{ $image }}" value="1"> {{ __('dashboard.form.remove_image') }}</label>
                            @endif
                            <input id="img-{{ $image }}" type="file" name="{{ $image }}_image" accept="image/jpeg,image/png,image/webp">
                        </div>
                    @endforeach
                </div>
                <small class="ar-help">{{ __('dashboard.form.image_rules') }}</small>

                <label>{{ __('dashboard.eco.gallery') }}</label>
                <div class="ar-gallery-manager">
                    <template x-for="(img, i) in gallery" :key="img.key">
                        <figure class="ar-gallery-thumb">
                            <img :src="img.url" alt="">
                            <input type="hidden" name="gallery[]" :value="img.key">
                            <div class="ar-thumb-actions">
                                <button type="button" @click="moveImage(i, -1)" :disabled="i === 0">←</button>
                                <button type="button" @click="moveImage(i, 1)" :disabled="i === gallery.length - 1">→</button>
                                <button type="button" class="is-danger" @click="removeImage(i)">✕</button>
                            </div>
                        </figure>
                    </template>
                    @if ($exists)
                        <label class="ar-gallery-add" x-show="gallery.length < {{ OrganizationForm::MAX_GALLERY }}">
                            <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addImages($event)">
                            <span x-show="!uploading">＋ {{ __('dashboard.form.add_photos') }}</span>
                            <span x-show="uploading" x-cloak>{{ __('dashboard.form.uploading') }}</span>
                        </label>
                    @else
                        <p class="ar-help">{{ __('dashboard.eco.save_first') }}</p>
                    @endif
                </div>
            </div>

            {{-- Identity --}}
            <div class="ar-tab-panel" x-show="tab === 'identity'" x-cloak>
                <label for="e-title">{{ __('dashboard.eco.fields.title') }} *</label>
                <input id="e-title" type="text" name="title" x-model="title" required maxlength="255">
                @if ($canStatus)
                    <label for="e-slug">Slug</label>
                    <input id="e-slug" type="text" name="slug" x-model="slug" maxlength="190">
                    <small class="ar-help">{{ url('/ecosystem') }}/<strong x-text="slugPreview()"></strong>/</small>
                @endif
                <div class="ar-form-grid">
                    <div>
                        <label for="e-type">{{ __('dashboard.eco.fields.type') }}</label>
                        <select id="e-type" name="type_id">
                            <option value="">—</option>
                            @foreach ($types as $type)<option value="{{ $type->id }}" @selected($typeId === $type->id)>{{ Ecosystem::typeName($type) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="e-category">{{ __('dashboard.eco.fields.category') }}</label>
                        <select id="e-category" name="category_id">
                            <option value="">—</option>
                            @foreach ($categories as $category)<option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ Ecosystem::categoryName($category) }}</option>@endforeach
                        </select>
                    </div>
                    <div class="ar-span-2"><label for="e-subtitle">{{ __('dashboard.eco.fields.subtitle') }}</label><input id="e-subtitle" type="text" name="subtitle" value="{{ $v('subtitle') }}"></div>
                    <div><label for="e-location">{{ __('dashboard.eco.fields.location') }}</label><input id="e-location" type="text" name="location" value="{{ $v('location') }}"></div>
                    <div><label for="e-since">{{ __('dashboard.eco.fields.since') }}</label><input id="e-since" type="text" name="since" value="{{ $v('since') }}" maxlength="20"></div>
                    <div>
                        <label for="e-level">{{ __('dashboard.eco.fields.partner_level') }}</label>
                        <select id="e-level" name="partner_level">
                            @foreach (OrganizationForm::PARTNER_LEVELS as $level)<option value="{{ $level }}" @selected($v('partner_level', 'Listed') === $level)>{{ $level }}</option>@endforeach
                        </select>
                    </div>
                    <div><label for="e-keywords">{{ __('dashboard.eco.fields.focus_keywords') }}</label><input id="e-keywords" type="text" name="focus_keywords" value="{{ old('focus_keywords', implode(', ', (array) $o->focus_keywords)) }}" placeholder="{{ __('dashboard.eco.fields.keywords_placeholder') }}"></div>
                    <div><label for="e-cta-label">{{ __('dashboard.eco.fields.cta_label') }}</label><input id="e-cta-label" type="text" name="main_cta_label" value="{{ $v('main_cta_label') }}" placeholder="Visit Website"></div>
                    <div><label for="e-cta-url">{{ __('dashboard.eco.fields.cta_url') }}</label><input id="e-cta-url" type="text" name="main_cta_url" value="{{ $v('main_cta_url') }}" placeholder="https://..."></div>
                </div>
            </div>

            {{-- Content --}}
            <div class="ar-tab-panel" x-show="tab === 'content'" x-cloak>
                <p class="ar-help">{{ __('dashboard.eco.html_help') }}</p>
                @foreach (['body' => 10, 'mission' => 5, 'vision' => 5] as $field => $rows)
                    <label for="e-{{ $field }}">{{ __("dashboard.eco.fields.{$field}") }}</label>
                    <x-rich-text variant="dashboard"><textarea id="e-{{ $field }}" name="{{ $field }}" rows="{{ $rows }}">{{ $v($field) }}</textarea></x-rich-text>
                @endforeach
            </div>

            {{-- Social --}}
            <div class="ar-tab-panel" x-show="tab === 'social'" x-cloak>
                <div class="ar-form-grid">
                    @foreach (OrganizationForm::SOCIAL as $network)
                        <div><label for="e-{{ $network }}">{{ __("dashboard.networks.{$network}") }}</label><input id="e-{{ $network }}" type="text" name="{{ $network }}_url" value="{{ $v("{$network}_url") }}" placeholder="https://..."></div>
                    @endforeach
                    <div><label for="e-email">Email</label><input id="e-email" type="email" name="email" value="{{ $v('email') }}"></div>
                </div>
            </div>

            {{-- Stats --}}
            <div class="ar-tab-panel" x-show="tab === 'stats'" x-cloak>
                <p class="ar-help">{{ __('dashboard.eco.stats_help') }}</p>
                <div class="ar-form-grid ar-grid-3">
                    @foreach (OrganizationForm::COUNTERS as $counter)
                        <div><label for="e-c-{{ $counter }}">{{ strtoupper($counter) }}</label><input id="e-c-{{ $counter }}" type="number" min="0" name="{{ $counter }}_count" value="{{ $v("{$counter}_count") }}"></div>
                    @endforeach
                </div>
            </div>

            {{-- Extra sections: JSON blocks --}}
            <div class="ar-tab-panel" x-show="tab === 'extra'" x-cloak>
                @foreach ($blockLabels as $name => $label)
                    <section class="ar-block-editor">
                        <input type="hidden" name="blocks[{{ $name }}]" :value="blockJson('{{ $name }}')">
                        <div class="ar-block-head">
                            <h2>{{ $label }} <em x-text="(blocks.{{ $name }} || []).length"></em></h2>
                            <button type="button" class="ar-add-row" @click="addItem('{{ $name }}')">+ {{ __('dashboard.eco.add_item') }}</button>
                        </div>
                        <p class="ar-help" x-show="!(blocks.{{ $name }} || []).length">{{ __('dashboard.eco.block_empty') }}</p>
                        <template x-for="(item, i) in (blocks.{{ $name }} || [])" :key="i">
                            <div class="ar-repeater-row ar-block-item">
                                <div class="ar-form-grid">
                                    @if (in_array($name, ['highlights', 'achievements'], true))
                                        <div><label>Icon</label><select x-model="item.icon">@foreach (OrganizationForm::ICONS as $icon)<option value="{{ $icon }}">{{ $icon }}</option>@endforeach</select></div>
                                    @endif
                                    @if ($name === 'timeline')
                                        <div><label>{{ __('dashboard.eco.fields.year') }}</label><input type="text" x-model="item.year"></div>
                                    @endif
                                    <div><label>{{ __('dashboard.eco.fields.item_title') }}</label><input type="text" x-model="item.title"></div>
                                    @if ($name === 'projects')
                                        <div><label>Type</label><select x-model="item.type">@foreach (OrganizationForm::PROJECT_TYPES as $t)<option>{{ $t }}</option>@endforeach</select></div>
                                        <div><label>Status</label><select x-model="item.status">@foreach (OrganizationForm::PROJECT_STATUSES as $s)<option>{{ $s }}</option>@endforeach</select></div>
                                        <div><label>{{ __('dashboard.eco.fields.image_url') }}</label><input type="url" x-model="item.image_url" placeholder="https://..."></div>
                                    @endif
                                    @if (in_array($name, ['projects', 'timeline'], true))
                                        <div><label>URL</label><input type="url" x-model="item.url" placeholder="https://..."></div>
                                    @endif
                                </div>
                                <label>{{ __('dashboard.eco.fields.text') }}</label>
                                <textarea rows="3" x-model="item.text"></textarea>
                                <div class="ar-resources">
                                    <strong>Resources / Links</strong>
                                    <template x-for="(res, r) in (item.resources || [])" :key="r">
                                        <div class="ar-resource-row">
                                            <input type="text" x-model="res.icon" maxlength="4" class="ar-icon-input">
                                            <input type="text" x-model="res.title" placeholder="{{ __('dashboard.eco.fields.item_title') }}">
                                            <input type="url" x-model="res.url" placeholder="https://...">
                                            <button type="button" class="is-danger" @click="item.resources.splice(r, 1)">✕</button>
                                        </div>
                                    </template>
                                    <button type="button" class="ar-link-btn" @click="addResource(item)">+ {{ __('dashboard.eco.add_resource') }}</button>
                                </div>
                                <div class="ar-item-tools">
                                    <button type="button" @click="moveItem('{{ $name }}', i, -1)" :disabled="i === 0">↑</button>
                                    <button type="button" @click="moveItem('{{ $name }}', i, 1)" :disabled="i === blocks.{{ $name }}.length - 1">↓</button>
                                    <button type="button" class="ar-remove-row" @click="removeItem('{{ $name }}', i)">{{ __('dashboard.form.remove') }}</button>
                                </div>
                            </div>
                        </template>
                    </section>
                @endforeach

                <section class="ar-block-editor">
                    <h2>Footer CTA</h2>
                    <div class="ar-form-grid">
                        <div><label for="e-vt">{{ __('dashboard.eco.fields.volunteer_title') }}</label><input id="e-vt" type="text" name="volunteer_title" value="{{ $v('volunteer_title') }}" placeholder="Μαζί για τη φύση και την άγρια ζωή"></div>
                        <div><label for="e-vb">{{ __('dashboard.eco.fields.volunteer_button') }}</label><input id="e-vb" type="text" name="volunteer_button" value="{{ $v('volunteer_button') }}"></div>
                        <div class="ar-span-2"><label for="e-vu">{{ __('dashboard.eco.fields.volunteer_url') }}</label><input id="e-vu" type="text" name="volunteer_url" value="{{ $v('volunteer_url') }}" placeholder="https://..."></div>
                    </div>
                    <label for="e-vtext">{{ __('dashboard.eco.fields.volunteer_text') }}</label>
                    <textarea id="e-vtext" name="volunteer_text" rows="4">{{ $v('volunteer_text') }}</textarea>
                </section>
            </div>

            {{-- Visibility --}}
            <div class="ar-tab-panel" x-show="tab === 'visibility'" x-cloak>
                @if ($exists && $o->demo_token && $o->dashboard_status === 'demo')
                    <div class="ar-alert ar-info">
                        {{ __('dashboard.eco.demo_link') }}: <code>{{ $previewUrl }}</code>
                        <button type="button" class="ar-link-btn" @click="copy(@js($previewUrl))">{{ __('dashboard.eco.copy') }}</button>
                    </div>
                @endif
                <div class="ar-visibility-grid">
                    @foreach (OrganizationForm::SECTIONS as $section)
                        <label class="ar-toggle">
                            <input type="hidden" name="show[{{ $section }}]" value="0">
                            <input type="checkbox" name="show[{{ $section }}]" value="1" @checked(old("show.{$section}", $exists ? $o->{"show_{$section}"} : true))>
                            <span>{{ __("dashboard.eco.sections.{$section}") }}</span>
                        </label>
                    @endforeach
                </div>
                <small class="ar-help">{{ __('dashboard.eco.visibility_help') }}</small>
                <div class="ar-form-grid">
                    <div>
                        <label for="e-connected">{{ __('dashboard.eco.sections.connected') }}</label>
                        <select id="e-connected" name="connected_mode">
                            @foreach (['auto', 'show', 'hide'] as $mode)<option value="{{ $mode }}" @selected($v('connected_mode', 'auto') === $mode)>{{ __("dashboard.eco.modes.{$mode}") }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="e-living">{{ __('dashboard.eco.sections.living') }}</label>
                        <select id="e-living" name="living_profile_mode">
                            @foreach (['hide', 'show'] as $mode)<option value="{{ $mode }}" @selected(($v('living_profile_mode') ?: 'hide') === $mode)>{{ __("dashboard.eco.modes.{$mode}") }}</option>@endforeach
                        </select>
                    </div>
                </div>
                @if ($isPlatform)
                    <h2 class="ar-form-subhead">Homepage</h2>
                    <div class="ar-form-grid">
                        <label class="ar-toggle"><input type="hidden" name="home_featured" value="0"><input type="checkbox" name="home_featured" value="1" @checked(old('home_featured', $o->home_featured))><span>{{ __('dashboard.eco.home_featured') }}</span></label>
                        <div><label for="e-order">{{ __('dashboard.eco.home_order') }}</label><input id="e-order" type="number" min="0" max="999" name="home_order" value="{{ $v('home_order', 10) }}"></div>
                    </div>
                @endif
            </div>

            {{-- English --}}
            <div class="ar-tab-panel" x-show="tab === 'english'" x-cloak>
                <p class="ar-dashboard-subtitle">{{ __('dashboard.form.english_help') }}</p>
                @foreach ($o->translatableFields() as $field)
                    @continue($o->isJsonTranslatable($field))
                    @php $long = in_array($field, OrganizationForm::RICH, true); $value = old("en.{$field}", $exists ? $o->translationFor('en', $field) : null); @endphp
                    <label for="en-{{ $field }}">{{ __("dashboard.eco.fields.{$field}") }} <em class="ar-lang">EN</em></label>
                    @if ($long && $field !== 'volunteer_text')
                        <x-rich-text variant="dashboard"><textarea id="en-{{ $field }}" name="en[{{ $field }}]" rows="{{ $field === 'body' ? 8 : 4 }}" lang="en">{{ $value }}</textarea></x-rich-text>
                    @elseif ($long)
                        <textarea id="en-{{ $field }}" name="en[{{ $field }}]" rows="4" lang="en">{{ $value }}</textarea>
                    @else
                        <input id="en-{{ $field }}" type="text" name="en[{{ $field }}]" value="{{ $value }}" lang="en">
                    @endif
                @endforeach
            </div>
        </form>

        {{-- Members (own forms; outside the profile form) --}}
        @if ($exists)
            <div class="ar-tab-panel" id="members" x-show="tab === 'members'" x-cloak>
                @include('dashboard.ecosystem.partials.members')
            </div>
        @endif

        {{-- Partner trail stewardship (own forms; outside the profile form) --}}
        @if ($exists)
            <div class="ar-tab-panel" id="trails" x-show="tab === 'trails'" x-cloak>
                @include('dashboard.ecosystem.partials.trails')
            </div>
        @endif

        @if ($exists && ($isPlatform || $role === 'owner'))
            <form method="post" action="{{ route('ecosystem.dashboard.destroy', $o->id) }}" class="ar-danger-zone" onsubmit="return confirm(@js(__('dashboard.eco.confirm_delete')))">
                @csrf @method('DELETE')
                <button type="submit" class="ar-btn ar-btn-danger">{{ __('dashboard.eco.delete') }}</button>
            </form>
        @endif
    </div>
</x-dashboard.eco-shell>
