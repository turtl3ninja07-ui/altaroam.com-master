@extends('admin.layouts.app')

@section('title', 'Trail Intelligence')
@section('heading', 'AltaRoam AI · Trail Intelligence Engine')
@section('breadcrumb', 'AI εργαλεία / Trail Intelligence')
@section('actions')
    <span @class(['a-badge', 'bg-emerald-100 text-emerald-800' => $ai->isConfigured(), 'bg-red-100 text-red-800' => ! $ai->isConfigured()])>
        {{ $ai->isConfigured() ? $ai->label().' · Ready' : 'API key missing' }}
    </span>
@endsection

@section('content')
@php
    $fieldLabels = [
        'route_title' => 'Τίτλος', 'location' => 'Τοποθεσία', 'distance' => 'Απόσταση', 'elevation' => 'Υψομετρικά', 'duration' => 'Διάρκεια',
        'difficulty' => 'Δυσκολία', 'season' => 'Εποχή', 'route_type' => 'Τύπος', 'suitable_for' => 'Κατάλληλο για',
        'start_point' => 'Αφετηρία', 'end_point' => 'Τερματισμός', 'overview' => 'Σύντομη περιγραφή', 'route_description' => 'Αναλυτική περιγραφή',
        'highlights' => 'Highlights', 'tips' => 'Tips', 'attention' => 'Προσοχή',
    ];
@endphp
<div x-data="trailBuilder({
        analyzeUrl: @js(route('admin.ai.routes.analyze')),
        generateUrl: @js(route('admin.ai.routes.generate')),
        csrf: @js(csrf_token()),
        hasKey: @js($ai->isConfigured()),
     })" class="space-y-6">

    @unless ($ai->isConfigured())
        <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">Δεν έχει ρυθμιστεί πάροχος AI.</p>
            <p class="mt-1">Η ανάλυση GPX (βήμα 1) λειτουργεί κανονικά. Για το AI draft (βήμα 2) όρισε <code>OPENAI_API_KEY</code> ή <code>GEMINI_API_KEY</code> στο <code>.env</code>.</p>
        </div>
    @endunless

    <x-admin.card title="Δεδομένα εισόδου">
        <form x-ref="form" @submit.prevent="analyze()" class="space-y-4">
            <div>
                <p class="a-label">1 · Δραστηριότητα</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($activities as $value => $label)
                        <label class="cursor-pointer">
                            <input type="radio" name="activity" value="{{ $value }}" class="peer sr-only" @checked($loop->first)>
                            <span class="a-btn peer-checked:border-emerald-700 peer-checked:bg-emerald-50 peer-checked:text-emerald-800">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="a-label" for="source_url">2 · Source URL (προαιρετικό)</label>
                    <input id="source_url" type="url" name="source_url" class="a-input" placeholder="επίσημη ή reference σελίδα της ίδιας διαδρομής">
                </div>
                <div>
                    <label class="a-label" for="gpx_file">3 · GPX (≤ 15 MB)</label>
                    <input id="gpx_file" type="file" name="gpx_file" accept=".gpx" required class="block text-sm file:mr-2 file:rounded file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5">
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="a-btn a-btn-primary" :disabled="busy">1 Ανάλυση GPX</button>
                <button type="button" class="a-btn a-btn-primary" :disabled="busy || !token || !hasKey" @click="generate()">2 Δημιουργία AI Draft</button>
            </div>
        </form>

        <ol class="mt-4 space-y-1 text-sm" x-show="steps.length" x-cloak>
            <template x-for="(s, i) in steps" :key="i">
                <li class="flex items-center gap-2">
                    <span x-text="s.done ? '✓' : (busy && i === steps.findIndex(x => !x.done) ? '…' : '○')" :class="s.done ? 'text-emerald-700' : 'text-zinc-400'"></span>
                    <span x-text="s.label" :class="!s.done && 'text-zinc-500'"></span>
                </li>
            </template>
        </ol>
        <p x-show="error" x-cloak class="mt-3 rounded-md bg-red-50 p-3 text-sm text-red-800" x-text="error"></p>
    </x-admin.card>

    <template x-if="analysis">
        <div class="space-y-6">
            <x-admin.card title="Αποτελέσματα ανάλυσης">
                <div class="flex flex-wrap gap-2 text-xs">
                    <template x-for="chip in statChips()" :key="chip">
                        <span class="a-badge bg-zinc-100 text-zinc-800" x-text="chip"></span>
                    </template>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                    <template x-for="tile in tiles()" :key="tile[0]">
                        <div class="rounded-md border border-zinc-200 p-3">
                            <p class="text-[11px] font-semibold text-zinc-500 uppercase" x-text="tile[0]"></p>
                            <p class="mt-1 text-sm font-medium" x-text="tile[1] || '—'"></p>
                        </div>
                    </template>
                </div>
                <div class="mt-4 space-y-1 text-sm text-zinc-700">
                    <p x-show="analysis.location"><strong>Τοποθεσία:</strong> <span x-text="analysis.location"></span>
                        <span class="text-zinc-500" x-text="analysis.geo?.confidence ? '(geo ' + analysis.geo.confidence + ')' : ''"></span></p>
                    <p x-show="analysis.osm_endpoint"><strong>OSM:</strong> <span x-text="analysis.osm_endpoint"></span> · <span x-text="analysis.pois_count + ' POIs'"></span></p>
                    <p x-show="analysis.source"><strong>Source:</strong> <span x-text="analysis.source?.title || analysis.source?.host"></span> (<span x-text="analysis.source?.word_count"></span> λέξεις)</p>
                    <p x-show="!analysis.source" class="text-zinc-500">Λειτουργία GPX-only (χωρίς source reference).</p>
                    <template x-for="w in (analysis.warnings || [])" :key="w"><p class="rounded bg-amber-50 px-2 py-1 text-amber-900" x-text="w"></p></template>
                </div>
                <details class="mt-4 text-xs">
                    <summary class="cursor-pointer font-medium text-zinc-600">Trail Intelligence Debug</summary>
                    <pre class="mt-2 max-h-96 overflow-auto rounded bg-zinc-900 p-3 text-zinc-100" x-text="JSON.stringify({route_sequence: analysis.analysis?.route_sequence, title: analysis.analysis?.title, poi_intelligence: analysis.analysis?.poi_intelligence, terrain: analysis.analysis?.terrain_intelligence, landscape: analysis.analysis?.landscape_intelligence, geo: analysis.geo}, null, 2)"></pre>
                </details>
            </x-admin.card>

            <form method="POST" action="{{ route('admin.ai.routes.create') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="token" :value="gpxToken">
                <template x-for="(v, k) in stats" :key="k"><input type="hidden" :name="`stats[${k}]`" :value="typeof v === 'object' ? '' : v"></template>
                <template x-for="(v, i) in needsVerification" :key="i"><input type="hidden" :name="`needs_verification[${i}]`" :value="v"></template>
                <template x-for="(v, k) in fields" :key="k">
                    <input type="hidden" :name="`fields[${k}]`" :value="v ?? ''" x-show="false" x-bind:disabled="labels[k] !== undefined">
                </template>

                <x-admin.card title="Προσχέδιο διαδρομής" description="Τα πεδία είναι επεξεργάσιμα. Το περιεχόμενο είναι προσχέδιο προς ανθρώπινο έλεγχο.">
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($fieldLabels as $key => $label)
                            <div @class(['sm:col-span-2' => in_array($key, ['route_title', 'overview', 'route_description', 'highlights', 'tips', 'attention'])])>
                                <label class="a-label">{{ $label }}</label>
                                @if (in_array($key, ['overview', 'route_description', 'highlights', 'tips', 'attention']))
                                    <textarea name="fields[{{ $key }}]" rows="{{ $key === 'route_description' ? 6 : 3 }}" class="a-input" x-model="fields.{{ $key }}"></textarea>
                                @else
                                    <input name="fields[{{ $key }}]" class="a-input" x-model="fields.{{ $key }}">
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-4 rounded-md bg-amber-50 p-3 text-sm text-amber-900" x-show="needsVerification.length">
                        <p class="font-semibold">Χρειάζεται επαλήθευση πριν τη δημοσίευση:</p>
                        <ul class="mt-1 list-disc pl-5"><template x-for="n in needsVerification" :key="n"><li x-text="n"></li></template></ul>
                    </div>
                </x-admin.card>
                <button class="a-btn a-btn-primary" :disabled="!fields.route_title">Δημιουργία πρόχειρης διαδρομής →</button>
            </form>
        </div>
    </template>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('trailBuilder', (cfg) => ({
            ...cfg,
            busy: false, error: '', token: null, gpxToken: null, analysis: null, stats: {}, fields: {}, needsVerification: [], steps: [],
            labels: @js($fieldLabels),
            async post(url, body) {
                const res = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': this.csrf, Accept: 'application/json' } });
                const json = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = json.errors ? Object.values(json.errors)[0][0] : null;
                    throw new Error(first || json.message || ('HTTP ' + res.status));
                }
                return json;
            },
            async run(labels, fn) {
                this.busy = true; this.error = '';
                this.steps = labels.map((label) => ({ label, done: false }));
                const timer = setInterval(() => { const s = this.steps.find((x) => !x.done); if (s && this.steps.indexOf(s) < this.steps.length - 1) s.done = true; }, 1800);
                try { await fn(); this.steps.forEach((s) => (s.done = true)); }
                catch (e) { this.error = e.message; }
                finally { clearInterval(timer); this.busy = false; }
            },
            analyze() {
                return this.run(['Ανάγνωση GPX', 'Τεχνική ανάλυση', 'Geo Intelligence', 'POI enrichment', 'Terrain Intelligence'], async () => {
                    const data = await this.post(this.analyzeUrl, new FormData(this.$refs.form));
                    this.analysis = data; this.token = data.token; this.gpxToken = data.token;
                    this.stats = data.stats || {}; this.hasKey = data.has_api_key ?? this.hasKey;
                    this.fields = { ...this.fields, ...(data.fields || {}) };
                    if (!this.fields.route_title) this.fields.route_title = data.analysis?.title?.title || '';
                });
            },
            generate() {
                return this.run(['Αποστολή τεκμηριωμένων δεδομένων', 'Δημιουργία AI draft', 'Συμπλήρωση φόρμας'], async () => {
                    const body = new FormData(); body.append('analysis_token', this.token);
                    const data = await this.post(this.generateUrl, body);
                    this.fields = { ...this.fields, ...(data.fields || {}) };
                    this.needsVerification = data.needs_verification || [];
                    this.token = null; // single use
                    Alpine.store('toasts').push(data.cached ? 'AI draft (από cache).' : 'Το AI draft δημιουργήθηκε.');
                });
            },
            statChips() {
                const s = this.stats || {};
                return [
                    s.distance_km != null && s.distance_km + ' km',
                    s.ascent_m != null && '+' + s.ascent_m + ' m',
                    s.descent_m != null && '−' + s.descent_m + ' m',
                    s.max_elevation_m != null && 'max ' + s.max_elevation_m + ' m',
                    s.max_grade_percent != null && 'grade ' + s.max_grade_percent + '%',
                    s.is_loop ? 'Κυκλική' : 'Γραμμική',
                    s.point_count && s.point_count + ' σημεία',
                ].filter(Boolean);
            },
            tiles() {
                const a = this.analysis?.analysis || {};
                return [
                    ['Δραστηριότητα', a.activity_label || this.analysis?.activity_label],
                    ['Δυσκολία', a.difficulty ? a.difficulty.difficulty + ' (' + a.difficulty.confidence + ')' : null],
                    ['Διάρκεια', a.time?.duration],
                    ['Εποχή', a.season?.season],
                    ['Φυσική κατάσταση', a.fitness_level],
                    ['Τεχνική δυσκολία', a.technical_difficulty],
                    ['Trail Confidence', a.confidence ? a.confidence.overall + ' (GPX ' + a.confidence.gpx + ' / Geo ' + a.confidence.geo + ')' : null],
                    ['Τίτλος (deterministic)', a.title?.title],
                ].concat(a.discipline ? [['MTB discipline', a.discipline]] : []);
            },
        }));
    });
</script>
@endpush
@endsection
