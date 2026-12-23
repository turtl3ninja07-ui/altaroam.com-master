{{-- Multi-day trail: format, total days and the stage editor (legacy ar_route_format / ar_total_days / ar_multiday_stages). --}}
@php use App\Support\Dashboard\RouteForm; @endphp
<div class="ar-form-grid ar-grid-3">
    <div>
        <label for="f-format">{{ __('dashboard.stages.format') }}</label>
        <select id="f-format" name="format" x-model="format">
            <option value="single">{{ __('dashboard.stages.single') }}</option>
            <option value="multi_day">{{ __('dashboard.stages.multi_day') }}</option>
        </select>
    </div>
    <div x-show="format === 'multi_day'">
        <label for="f-days">{{ __('dashboard.stages.total_days') }}</label>
        <input id="f-days" type="number" name="total_days" min="1" max="365" value="{{ $v('total_days') }}">
    </div>
    <div x-show="format === 'multi_day'">
        <label for="f-ldt">{{ __('dashboard.stages.long_distance_type') }}</label>
        <input id="f-ldt" type="text" name="long_distance_type" value="{{ $v('long_distance_type') }}" placeholder="{{ __('dashboard.stages.long_distance_placeholder') }}">
    </div>
</div>

<div class="ar-stages" x-show="format === 'multi_day'" x-cloak>
    <template x-for="(stage, i) in stages" :key="stage.id || ('new-' + i)">
        <details class="ar-passport-card ar-stage-card" open>
            <summary>
                <span><b x-text="stage.day || (i + 1)"></b><strong x-text="stage.title || @js(__('dashboard.stages.untitled'))"></strong></span>
                <span class="ar-stage-tools">
                    <button type="button" @click.prevent="moveStage(i, -1)" :disabled="i === 0" aria-label="{{ __('dashboard.form.move_up') }}">↑</button>
                    <button type="button" @click.prevent="moveStage(i, 1)" :disabled="i === stages.length - 1" aria-label="{{ __('dashboard.form.move_down') }}">↓</button>
                    <button type="button" class="is-danger" @click.prevent="removeStage(i)">{{ __('dashboard.form.remove') }}</button>
                </span>
            </summary>
            <div class="ar-passport-card-body">
                <input type="hidden" :name="`stages[${i}][id]`" :value="stage.id || ''">
                <div class="ar-form-grid ar-grid-4">
                    <div><label>{{ __('dashboard.stages.day') }}</label><input type="number" min="1" max="365" :name="`stages[${i}][day]`" x-model="stage.day"></div>
                    <div class="ar-span-3"><label>{{ __('dashboard.stages.title') }}</label><input type="text" :name="`stages[${i}][title]`" x-model="stage.title"></div>
                    <div><label>{{ __('dashboard.stages.start') }}</label><input type="text" :name="`stages[${i}][start]`" x-model="stage.start"></div>
                    <div><label>{{ __('dashboard.stages.finish') }}</label><input type="text" :name="`stages[${i}][finish]`" x-model="stage.finish"></div>
                    <div><label>{{ __('dashboard.stages.distance') }}</label><input type="number" step="0.01" min="0" :name="`stages[${i}][distance_km]`" x-model="stage.distance_km"></div>
                    <div><label>{{ __('dashboard.stages.ascent') }}</label><input type="number" min="0" :name="`stages[${i}][ascent_m]`" x-model="stage.ascent_m"></div>
                    <div>
                        <label>{{ __('dashboard.fields.difficulty') }}</label>
                        <select :name="`stages[${i}][difficulty]`" x-model="stage.difficulty">
                            <option value="">—</option>
                            @foreach (RouteForm::STAGE_DIFFICULTIES as $d)<option value="{{ $d }}">{{ __("dashboard.stage_difficulty.{$d}") }}</option>@endforeach
                        </select>
                    </div>
                    <div><label>{{ __('dashboard.stages.linked_route') }}</label><input type="number" min="1" :name="`stages[${i}][linked_route_id]`" x-model="stage.linked_route_id" placeholder="ID"></div>
                    <div class="ar-span-2"><label>{{ __('dashboard.stages.gpx_url') }}</label><input type="url" :name="`stages[${i}][gpx_url]`" x-model="stage.gpx_url" placeholder="https://...">
                        <label class="ar-stage-gpx-btn" :class="{ 'is-busy': stage.gpxUploading }">
                            <input type="file" accept=".gpx,application/gpx+xml" class="sr-only" :disabled="!!stage.gpxUploading" @change="uploadStageGpx(stage, $event)">
                            <span x-show="!stage.gpxUploading" x-text="stage.gpx_url ? @js(__('dashboard.stages.gpx_replace')) : @js(__('dashboard.stages.gpx_upload'))"></span>
                            <span x-show="stage.gpxUploading" x-cloak>{{ __('dashboard.form.uploading') }}</span>
                        </label>
                        <small class="ar-help" :class="{ 'is-error': stage.gpxError }" role="status" x-text="stage.gpxError || @js(__('dashboard.stages.gpx_help'))"></small>
                    </div>
                    <div class="ar-span-2"><label>{{ __('dashboard.stages.source_url') }}</label><input type="url" :name="`stages[${i}][source_url]`" x-model="stage.source_url" placeholder="https://..."></div>
                </div>
                <label>{{ __('dashboard.stages.description') }}</label>
                <textarea rows="4" :name="`stages[${i}][description]`" x-model="stage.description"></textarea>
                <label>{{ __('dashboard.fields.attention') }}</label>
                <textarea rows="2" :name="`stages[${i}][attention]`" x-model="stage.attention"></textarea>
                @if ($canModerate)
                    <div class="ar-form-grid ar-grid-4 ar-moderator-fields">
                        <div>
                            <label>{{ __('dashboard.stages.verification') }}</label>
                            <select :name="`stages[${i}][verification_status]`" x-model="stage.verification_status">
                                <option value="">—</option>
                                @foreach (RouteForm::STAGE_VERIFICATION as $s)<option value="{{ $s }}">{{ __("dashboard.stages.verification_options.{$s}") }}</option>@endforeach
                            </select>
                        </div>
                        <div><label>{{ __('dashboard.passport.last_verified_at') }}</label><input type="date" :name="`stages[${i}][last_verified_at]`" x-model="stage.last_verified_at"></div>
                        <div><label>{{ __('dashboard.stages.managed_by') }}</label><input type="text" :name="`stages[${i}][managed_by]`" x-model="stage.managed_by"></div>
                        <div><label>{{ __('dashboard.stages.evidence_url') }}</label><input type="url" :name="`stages[${i}][evidence_url]`" x-model="stage.evidence_url"></div>
                    </div>
                    <label>{{ __('dashboard.stages.verification_reason') }}</label>
                    <textarea rows="2" :name="`stages[${i}][verification_reason]`" x-model="stage.verification_reason"></textarea>
                @endif
            </div>
        </details>
    </template>
    <button type="button" class="ar-add-row" @click="addStage()">+ {{ __('dashboard.stages.add') }}</button>
</div>
