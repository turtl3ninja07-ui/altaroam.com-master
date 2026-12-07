@extends('admin.layouts.app')

@section('title', 'Εισαγωγή δικτύου μονοπατιών')
@section('heading', 'Εισαγωγή δικτύου μονοπατιών')
@section('breadcrumb', 'Εισαγωγές / Δίκτυο μονοπατιών')
@section('actions')
    <span @class(['a-badge', 'bg-emerald-100 text-emerald-800' => $ai->isConfigured(), 'bg-zinc-100 text-zinc-600' => ! $ai->isConfigured()])>
        {{ $ai->isConfigured() ? 'AI · '.$ai->label() : 'AI: χωρίς API key' }}
    </span>
@endsection

@section('content')
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <form method="POST" action="{{ route('admin.imports.trail-network.store') }}" enctype="multipart/form-data" class="space-y-6"
              x-data="{ orgMode: @js(old('new_organization') ? 'new' : 'existing'), count: 0, busy: false }" @submit="busy = true">
            @csrf
            <x-admin.card title="1 · Φορέας διαχείρισης" description="Οι διαδρομές δημιουργούνται ως «Official», με διαχειριστή αυτόν τον φορέα EcoSystem και τον ίδιο ως partner.">
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" value="existing" x-model="orgMode"> Υπάρχων φορέας</label>
                    <label class="flex items-center gap-2"><input type="radio" value="new" x-model="orgMode"> Νέος φορέας (πρόχειρος)</label>
                </div>
                <div class="mt-3" x-show="orgMode === 'existing'">
                    <label class="a-label" for="organization_id">Φορέας</label>
                    <select id="organization_id" name="organization_id" class="a-input" :disabled="orgMode !== 'existing'">
                        <option value="">— Επιλογή —</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}" @selected(old('organization_id', request('organization')) == $org->id)>{{ $org->title }}{{ $org->status !== 'published' ? ' ('.$org->status.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mt-3" x-show="orgMode === 'new'" x-cloak>
                    <label class="a-label" for="new_organization">Όνομα νέου φορέα</label>
                    <input id="new_organization" name="new_organization" value="{{ old('new_organization') }}" class="a-input" maxlength="200" :disabled="orgMode !== 'new'" placeholder="π.χ. Menalon Trail">
                    <p class="mt-1 text-xs text-zinc-500">Δημιουργείται ως πρόχειρο προφίλ EcoSystem· συμπλήρωσέ το αργότερα από το EcoSystem.</p>
                </div>
            </x-admin.card>

            <x-admin.card title="2 · Αρχεία" description="Πολλά .gpx μαζί ή ένα/περισσότερα .zip. Έως 8 MB ανά GPX, έως {{ \App\Services\Imports\TrailNetworkImporter::MAX_FILES }} αρχεία ανά παρτίδα. Κάθε αρχείο ελέγχεται αυστηρά.">
                <div class="space-y-4">
                    <div>
                        <label class="a-label" for="files">GPX ή ZIP</label>
                        <input id="files" type="file" name="files[]" multiple required accept=".gpx,.zip,application/zip,application/gpx+xml"
                               @change="count = $event.target.files.length"
                               class="block text-sm file:mr-2 file:rounded file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5">
                        <p class="mt-1 text-xs text-zinc-500" x-show="count" x-cloak><span x-text="count"></span> αρχεία επιλέχθηκαν.</p>
                    </div>
                    <div>
                        <label class="a-label" for="manifest">Manifest CSV/JSON (προαιρετικό)</label>
                        <input id="manifest" type="file" name="manifest" accept=".csv,.json,text/csv,application/json"
                               class="block text-sm file:mr-2 file:rounded file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5">
                        <p class="mt-1 text-xs text-zinc-500">
                            Στήλες: <code>file</code> (όνομα GPX), <code>title</code>, <code>title_en</code>, <code>description</code>, <code>difficulty</code> (easy/moderate/hard ή Εύκολη/Μέτρια/Δύσκολη),
                            <code>network</code>, <code>ref</code>, <code>official_source_url</code>, <code>trail_status</code>. Ό,τι λείπει συμπληρώνεται από το Trail Intelligence.
                        </p>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="3 · Επιλογές">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="a-label" for="official_source_url">Επίσημη σελίδα δικτύου (προεπιλογή)</label>
                        <input id="official_source_url" type="url" name="official_source_url" value="{{ old('official_source_url') }}" class="a-input" placeholder="https://…">
                    </div>
                    <div>
                        <label class="a-label" for="trail_status">Κατάσταση μονοπατιού (όταν δεν δίνεται στο manifest)</label>
                        <select id="trail_status" name="trail_status" class="a-input">
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected(old('trail_status', 'unknown') === $status)>{{ \App\Admin\Resources\RouteResource::TRAIL_STATUS[$status] ?? $status }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="mt-4 space-y-2 text-sm">
                    <label class="flex items-start gap-2">
                        <input type="hidden" name="geo" value="0">
                        <input type="checkbox" name="geo" value="1" class="mt-0.5" @checked(old('geo', true))>
                        <span>Γεωαναφορά μέσω OpenStreetMap (Nominatim/Overpass) για τοποθεσία, περιοχή και σημεία ενδιαφέροντος. <span class="text-zinc-500">Πιο αργό (~10″ ανά αρχείο)· χωρίς αυτό γίνεται μόνο η τοπική ανάλυση.</span></span>
                    </label>
                    <label @class(['flex items-start gap-2', 'opacity-50' => ! $ai->isConfigured()])>
                        <input type="hidden" name="ai" value="0">
                        <input type="checkbox" name="ai" value="1" class="mt-0.5" @disabled(! $ai->isConfigured()) @checked(old('ai'))>
                        <span>Συγγραφή ελληνικού κειμένου με τον AI route writer (overview, περιγραφή, highlights, tips).
                            @unless ($ai->isConfigured())<span class="text-zinc-500">Απαιτεί <code>OPENAI_API_KEY</code> ή <code>GEMINI_API_KEY</code>.</span>@endunless
                        </span>
                    </label>
                </div>
                <p class="mt-4 text-xs text-zinc-500">Έως {{ \App\Services\Imports\TrailNetworkImporter::INLINE_LIMIT }} αρχεία χωρίς AI εκτελούνται αμέσως· μεγαλύτερες παρτίδες μπαίνουν στην ουρά (<code>php artisan queue:work</code>) και βλέπεις την πρόοδο ζωντανά.</p>
            </x-admin.card>

            <div class="flex justify-end">
                <button class="a-btn a-btn-primary" :disabled="busy" x-text="busy ? 'Ανέβασμα…' : 'Έναρξη εισαγωγής'">Έναρξη εισαγωγής</button>
            </div>
        </form>
    </div>

    <div class="space-y-6">
        <x-admin.card title="Πώς δουλεύει">
            <ol class="list-decimal space-y-1.5 pl-4 text-sm text-zinc-700">
                <li>Αυστηρός έλεγχος GPX (GPX 1.0/1.1, χωρίς DOCTYPE, ≤ 75.000 σημεία).</li>
                <li>Έλεγχος διπλοτύπων: ίδιο αρχείο (sha256) ή ίδια αφετηρία/τερματισμός (≤ 100 m) με μήκος ±5%.</li>
                <li>Αποθήκευση GPX, στατιστικά, Trail Intelligence (δυσκολία, διάρκεια, περιοχή, ορόσημα).</li>
                <li>Δημιουργία <strong>πρόχειρων</strong> διαδρομών — έλεγξε και δημοσίευσε από τις Διαδρομές.</li>
            </ol>
        </x-admin.card>

        <x-admin.card title="Πρόσφατες εισαγωγές">
            @forelse ($logs as $log)
                <a href="{{ route('admin.imports.trail-network.show', $log->id) }}" class="-mx-2 block rounded-md px-2 py-2 text-sm hover:bg-zinc-50">
                    <div class="flex items-center justify-between gap-2">
                        <span class="truncate font-medium">{{ $log->organization?->title ?? '—' }}</span>
                        @include('admin.imports._status-badge', ['status' => $log->status])
                    </div>
                    <p class="mt-0.5 text-xs text-zinc-500">
                        {{ $log->created_at->format('d/m/Y H:i') }} · {{ $log->user?->display_name ?? 'CLI' }} ·
                        {{ $log->created_count }} νέες / {{ $log->skipped_count }} διπλότυπες / {{ $log->failed_count }} σφάλματα
                    </p>
                </a>
            @empty
                <p class="text-sm text-zinc-500">Καμία εισαγωγή ακόμα.</p>
            @endforelse
        </x-admin.card>
    </div>
</div>
@endsection
