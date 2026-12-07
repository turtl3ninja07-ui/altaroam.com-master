{{-- Trail Passport / Official Trail Experience (legacy altaroam_route_authority_field). Editors/admins only; contributors see it locked. --}}
@php use App\Support\Dashboard\RouteForm; @endphp
<section class="ar-authority-form-section ar-passport-builder">
    <div class="ar-authority-form-head">
        <div>
            <span>TRAIL PASSPORT</span>
            <h2>Official Trail Experience</h2>
            <p>{{ __('dashboard.passport.intro') }}</p>
        </div>
        <strong class="ar-authority-access-badge">{{ $canModerate ? '🛡 AltaRoam Verification' : '🔒 Community Route' }}</strong>
    </div>

    <div class="ar-authority-levels" role="radiogroup" aria-label="{{ __('dashboard.passport.level') }}">
        @foreach (['community' => '👤', 'official' => '🤝', 'certified' => '🏅'] as $level => $icon)
            <label class="ar-authority-level" :class="{ 'is-active': source === '{{ $level }}' }" @class(['is-locked' => $lock && $level !== 'community'])>
                <input type="radio" @if ($canModerate) name="source" @endif value="{{ $level }}" x-model="source" @disabled($lock && $level !== 'community')>
                <span class="ar-authority-level-icon">{{ $icon }}</span>
                <span class="ar-authority-level-copy"><strong>{{ __("dashboard.passport.levels.{$level}") }}</strong><small>{{ __("dashboard.passport.levels.{$level}_text") }}</small></span>
                <span class="ar-authority-level-check">✓</span>
            </label>
        @endforeach
    </div>

    <div class="ar-authority-community-message" x-show="source === 'community'">
        <span>✓</span>
        <div><strong>Community Route</strong><p>{{ __('dashboard.passport.community_message') }}</p></div>
    </div>

    <fieldset class="ar-official-workspace" x-show="source !== 'community'" x-cloak @disabled($lock)>
        <details class="ar-passport-card" open>
            <summary><span><b>01</b><i>🚦</i><strong>Trail Status</strong></span><em>{{ __('dashboard.passport.status_sub') }}</em></summary>
            <div class="ar-passport-card-body ar-authority-fields">
                @foreach (['trail_status' => RouteForm::TRAIL_STATUS, 'trail_condition' => RouteForm::TRAIL_CONDITION, 'trail_marking' => RouteForm::TRAIL_MARKING] as $field => $options)
                    <div class="ar-authority-field">
                        <label for="p-{{ $field }}">{{ __("dashboard.passport.{$field}") }}</label>
                        <select id="p-{{ $field }}" name="{{ $field }}">
                            @foreach ($options as $option)
                                <option value="{{ $option }}" @selected($v($field) === $option)>{{ __("dashboard.passport.options.{$field}.{$option}") }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                @foreach (['last_inspection_at', 'last_maintenance_at', 'next_inspection_at'] as $field)
                    <div class="ar-authority-field"><label for="p-{{ $field }}">{{ __("dashboard.passport.{$field}") }}</label><input id="p-{{ $field }}" type="date" name="{{ $field }}" value="{{ $v($field) }}"></div>
                @endforeach
                <div class="ar-authority-field ar-field-wide">
                    <label for="p-warning">{{ __('dashboard.fields.trail_warning') }}</label>
                    <textarea id="p-warning" name="trail_warning" rows="3" placeholder="{{ __('dashboard.passport.warning_placeholder') }}">{{ $v('trail_warning') }}</textarea>
                </div>
            </div>
        </details>

        <details class="ar-passport-card" open>
            <summary><span><b>02</b><i>✓</i><strong>Data Quality</strong></span><em>{{ __('dashboard.passport.quality_sub') }}</em></summary>
            <div class="ar-passport-card-body">
                <div class="ar-quality-grid">
                    @foreach (RouteForm::DATA_QUALITY as $key)
                        <label class="ar-quality-check"><input type="checkbox" name="data_quality[]" value="{{ $key }}" @checked(in_array($key, $quality, true))><span>✓</span><strong>{{ __("dashboard.passport.quality.{$key}") }}</strong></label>
                    @endforeach
                </div>
                <div class="ar-authority-fields ar-compact-grid">
                    <div class="ar-authority-field"><label for="p-source-url">{{ __('dashboard.passport.official_source_url') }}</label><input id="p-source-url" type="url" name="official_source_url" value="{{ $v('official_source_url') }}" placeholder="https://..."></div>
                    <div class="ar-authority-field"><label for="p-verified">{{ __('dashboard.passport.last_verified_at') }}</label><input id="p-verified" type="date" name="last_verified_at" value="{{ $v('last_verified_at') }}"></div>
                </div>
            </div>
        </details>

        <details class="ar-passport-card" open>
            <summary><span><b>03</b><i>◇</i><strong>Trail Partners</strong></span><em>EcoSystem organizations</em></summary>
            <div class="ar-passport-card-body ar-authority-fields">
                <div class="ar-authority-field">
                    <label for="p-managed">{{ __('dashboard.passport.managed_by') }}</label>
                    <select id="p-managed" name="managed_by_organization_id">
                        <option value="">{{ __('dashboard.passport.choose_org') }}</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}" @selected((int) $v('managed_by_organization_id') === $org->id)>{{ $org->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ar-authority-field">
                    <label for="p-partners">{{ __('dashboard.passport.partners') }}</label>
                    <select id="p-partners" name="partners[]" multiple size="7">
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}" @selected(in_array($org->id, $partners, true))>{{ $org->title }}</option>
                        @endforeach
                    </select>
                    <small class="ar-help">{{ __('dashboard.passport.multi_help') }}</small>
                </div>
            </div>
        </details>

        <details class="ar-passport-card">
            <summary><span><b>04</b><i>↻</i><strong>Trail Timeline</strong></span><em>Activity feed</em></summary>
            <div class="ar-passport-card-body">
                <div class="ar-repeater">
                    <template x-for="(row, i) in timeline" :key="i">
                        <div class="ar-repeater-row">
                            <div class="ar-repeater-grid">
                                <input type="date" :name="`timeline[${i}][date]`" x-model="row.date">
                                <input type="text" :name="`timeline[${i}][title]`" x-model="row.title" placeholder="{{ __('dashboard.passport.timeline_title') }}">
                                <select :name="`timeline[${i}][organization_id]`" x-model="row.organization_id">
                                    <option value="">{{ __('dashboard.passport.org_short') }}</option>
                                    @foreach ($organizations as $org)<option value="{{ $org->id }}">{{ $org->title }}</option>@endforeach
                                </select>
                                <textarea :name="`timeline[${i}][description]`" x-model="row.description" rows="2" placeholder="{{ __('dashboard.passport.description') }}"></textarea>
                            </div>
                            <button type="button" class="ar-remove-row" @click="timeline.splice(i, 1)">{{ __('dashboard.form.remove') }}</button>
                        </div>
                    </template>
                    <button type="button" class="ar-add-row" @click="addTimeline()">+ {{ __('dashboard.passport.add_timeline') }}</button>
                </div>
            </div>
        </details>

        <details class="ar-passport-card" :class="{ 'is-disabled': source !== 'certified' }">
            <summary><span><b>05</b><i>★</i><strong>Certifications</strong></span><em>{{ __('dashboard.passport.cert_sub') }}</em></summary>
            <fieldset class="ar-passport-card-body" :disabled="source !== 'certified'">
                <div class="ar-authority-fields ar-compact-grid">
                    <div class="ar-authority-field">
                        <label for="p-cert-type">{{ __('dashboard.passport.certification_type') }}</label>
                        <select id="p-cert-type" name="certification_type">
                            <option value="">{{ __('dashboard.passport.no_certification') }}</option>
                            @foreach (RouteForm::CERTIFICATION_TYPES as $type)
                                <option value="{{ $type }}" @selected($v('certification_type') === $type)>{{ __("dashboard.passport.cert_types.{$type}") }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ar-authority-field"><label for="p-cert-body">{{ __('dashboard.passport.certification_body') }}</label><input id="p-cert-body" type="text" name="certification_body" value="{{ $v('certification_body') }}"></div>
                </div>
                <div class="ar-repeater">
                    <template x-for="(row, i) in certifications" :key="i">
                        <div class="ar-repeater-row">
                            <div class="ar-repeater-grid cert">
                                <input type="text" :name="`certifications[${i}][title]`" x-model="row.title" placeholder="{{ __('dashboard.passport.timeline_title') }}">
                                <input type="text" :name="`certifications[${i}][issuer]`" x-model="row.issuer" placeholder="Issuer">
                                <input type="date" :name="`certifications[${i}][date]`" x-model="row.date">
                                <input type="url" :name="`certifications[${i}][url]`" x-model="row.url" placeholder="Certificate link">
                            </div>
                            <button type="button" class="ar-remove-row" @click="certifications.splice(i, 1)">{{ __('dashboard.form.remove') }}</button>
                        </div>
                    </template>
                    <button type="button" class="ar-add-row" @click="addCertification()">+ {{ __('dashboard.passport.add_cert') }}</button>
                </div>
            </fieldset>
        </details>
    </fieldset>

    <div class="ar-authority-form-note"><span>ℹ</span><p>{{ $canModerate ? __('dashboard.passport.note_moderator') : __('dashboard.passport.note_locked') }}</p></div>
</section>
