{{-- Multi-day stages (G.5) with per-stage verification (H) and English text --}}
@php
    $rows = old('stage_rows', $model?->stages->map(fn ($s) => [
        'id' => $s->id, 'day' => $s->day, 'title' => $s->title, 'difficulty' => $s->difficulty, 'start' => $s->start, 'finish' => $s->finish,
        'distance_km' => $s->distance_km, 'ascent_m' => $s->ascent_m, 'description' => $s->description, 'gpx_url' => $s->gpx_url,
        'source_url' => $s->source_url, 'linked_route_id' => $s->linked_route_id, 'verification_status' => $s->verification_status,
        'verification_reason' => $s->verification_reason, 'last_verified_at' => $s->last_verified_at?->format('Y-m-d'), 'managed_by' => $s->managed_by,
        'evidence_url' => $s->evidence_url, 'attention' => $s->attention,
        'map_bounds' => is_array($s->map_bounds) ? implode(',', $s->map_bounds) : $s->map_bounds,
        'en' => ['title' => $s->translationFor('en', 'title'), 'description' => $s->translationFor('en', 'description'), 'attention' => $s->translationFor('en', 'attention')],
    ])->all() ?? []);
    $blank = ['id' => null, 'day' => '', 'title' => '', 'difficulty' => '', 'start' => '', 'finish' => '', 'distance_km' => '', 'ascent_m' => '', 'description' => '',
        'gpx_url' => '', 'source_url' => '', 'linked_route_id' => '', 'verification_status' => '', 'verification_reason' => '', 'last_verified_at' => '',
        'managed_by' => '', 'evidence_url' => '', 'attention' => '', 'map_bounds' => '', 'en' => ['title' => '', 'description' => '', 'attention' => '']];
@endphp
<input type="hidden" name="stages_present" value="1">
<div x-data="repeater(@js($rows), @js($blank))" class="space-y-3">
    <div class="flex items-center justify-between">
        <label class="a-label mb-0">Στάδια (<span x-text="rows.length"></span>)</label>
        <button type="button" class="a-btn a-btn-sm" @click="add(); rows[rows.length - 1].day = rows.length">+ Ημέρα</button>
    </div>
    <template x-for="(row, i) in rows" :key="i">
        <details class="rounded-lg border border-zinc-200" :open="!row.id">
            <summary class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm">
                <span class="a-badge bg-zinc-900 text-white" x-text="'Ημέρα ' + (row.day || i + 1)"></span>
                <span class="flex-1 truncate font-medium" x-text="row.title || '(χωρίς τίτλο)'"></span>
                <span class="text-xs text-zinc-500" x-text="row.distance_km ? row.distance_km + ' km' : ''"></span>
                <span class="a-badge bg-zinc-100 text-zinc-700" x-show="row.verification_status" x-text="row.verification_status"></span>
            </summary>
            <div class="grid gap-3 border-t border-zinc-100 p-3 sm:grid-cols-6">
                <input type="hidden" :name="`stage_rows[${i}][id]`" :value="row.id ?? ''">
                <div><label class="a-label">Ημέρα</label><input type="number" min="0" class="a-input" :name="`stage_rows[${i}][day]`" x-model="row.day"></div>
                <div class="sm:col-span-3"><label class="a-label">Τίτλος</label><input class="a-input" :name="`stage_rows[${i}][title]`" x-model="row.title"></div>
                <div class="sm:col-span-2"><label class="a-label">Δυσκολία</label>
                    <select class="a-input" :name="`stage_rows[${i}][difficulty]`" x-model="row.difficulty">
                        <option value="">—</option><option value="easy">Εύκολο</option><option value="moderate">Μέτριο</option><option value="difficult">Δύσκολο</option>
                    </select>
                </div>
                <div class="sm:col-span-2"><label class="a-label">Αφετηρία</label><input class="a-input" :name="`stage_rows[${i}][start]`" x-model="row.start"></div>
                <div class="sm:col-span-2"><label class="a-label">Τερματισμός</label><input class="a-input" :name="`stage_rows[${i}][finish]`" x-model="row.finish"></div>
                <div><label class="a-label">km</label><input type="number" step="0.1" class="a-input" :name="`stage_rows[${i}][distance_km]`" x-model="row.distance_km"></div>
                <div><label class="a-label">Ανάβαση μ</label><input type="number" class="a-input" :name="`stage_rows[${i}][ascent_m]`" x-model="row.ascent_m"></div>
                <div class="sm:col-span-6"><label class="a-label">Περιγραφή</label><textarea rows="3" class="a-input" :name="`stage_rows[${i}][description]`" x-model="row.description"></textarea></div>
                <div class="sm:col-span-3"><label class="a-label">GPX URL</label><input class="a-input" :name="`stage_rows[${i}][gpx_url]`" x-model="row.gpx_url"></div>
                <div class="sm:col-span-3"><label class="a-label">Source URL</label><input class="a-input" :name="`stage_rows[${i}][source_url]`" x-model="row.source_url"></div>
                <div class="sm:col-span-3"><label class="a-label">Σύνδεση με διαδρομή</label>
                    <select class="a-input" :name="`stage_rows[${i}][linked_route_id]`" x-model="row.linked_route_id">
                        <option value="">—</option>
                        @foreach ($routeOptions as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach
                    </select>
                </div>
                <div class="sm:col-span-3"><label class="a-label">Map bounds (west,south,east,north)</label><input class="a-input font-mono text-xs" :name="`stage_rows[${i}][map_bounds]`" x-model="row.map_bounds"></div>
                <div class="sm:col-span-2"><label class="a-label">Επαλήθευση</label>
                    <select class="a-input" :name="`stage_rows[${i}][verification_status]`" x-model="row.verification_status">
                        <option value="">—</option><option value="verified">Verified</option><option value="partially_verified">Partially verified</option><option value="unverified">Unverified</option>
                    </select>
                </div>
                <div class="sm:col-span-2"><label class="a-label">Τελ. επαλήθευση</label><input type="date" class="a-input" :name="`stage_rows[${i}][last_verified_at]`" x-model="row.last_verified_at"></div>
                <div class="sm:col-span-2"><label class="a-label">Διαχείριση</label><input class="a-input" :name="`stage_rows[${i}][managed_by]`" x-model="row.managed_by"></div>
                <div class="sm:col-span-3"><label class="a-label">Evidence URL</label><input class="a-input" :name="`stage_rows[${i}][evidence_url]`" x-model="row.evidence_url"></div>
                <div class="sm:col-span-3"><label class="a-label">Αιτιολογία επαλήθευσης</label><input class="a-input" :name="`stage_rows[${i}][verification_reason]`" x-model="row.verification_reason"></div>
                <div class="sm:col-span-6"><label class="a-label">Προσοχή</label><textarea rows="2" class="a-input" :name="`stage_rows[${i}][attention]`" x-model="row.attention"></textarea></div>
                <fieldset class="space-y-2 rounded-md bg-sky-50/60 p-2 sm:col-span-6">
                    <legend class="text-xs font-semibold text-sky-800">English</legend>
                    <input class="a-input" placeholder="Title (EN)" :name="`stage_rows[${i}][en][title]`" x-model="row.en.title">
                    <textarea rows="2" class="a-input" placeholder="Description (EN)" :name="`stage_rows[${i}][en][description]`" x-model="row.en.description"></textarea>
                    <textarea rows="2" class="a-input" placeholder="Attention (EN)" :name="`stage_rows[${i}][en][attention]`" x-model="row.en.attention"></textarea>
                </fieldset>
                <div class="flex gap-1 sm:col-span-6">
                    <button type="button" class="a-btn a-btn-sm" @click="move(i, -1)">↑</button>
                    <button type="button" class="a-btn a-btn-sm" @click="move(i, 1)">↓</button>
                    <button type="button" class="a-btn a-btn-sm ml-auto text-red-700" @click="remove(i)">Αφαίρεση σταδίου</button>
                </div>
            </div>
        </details>
    </template>
</div>
