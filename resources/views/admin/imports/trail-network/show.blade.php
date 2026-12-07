@extends('admin.layouts.app')

@section('title', 'Εισαγωγή δικτύου #'.$log->id)
@section('heading', 'Εισαγωγή δικτύου · '.($log->organization?->title ?? '—'))
@section('breadcrumb')
    <a href="{{ route('admin.imports.trail-network.index') }}" class="hover:text-zinc-900">Εισαγωγές / Δίκτυο μονοπατιών</a> / #{{ $log->id }}
@endsection
@section('actions')
    <a href="{{ route('admin.routes.index', ['source' => 'official', 'status' => 'draft']) }}" class="a-btn">Πρόχειρες official διαδρομές</a>
    <a href="{{ route('admin.imports.trail-network.index') }}" class="a-btn a-btn-primary">+ Νέα εισαγωγή</a>
@endsection

@section('content')
@php
    $statusLabels = ['created' => 'Δημιουργήθηκε', 'skipped' => 'Διπλότυπο', 'failed' => 'Σφάλμα'];
    $difficultyLabels = \App\Admin\Resources\RouteResource::DIFFICULTIES;
@endphp
<div x-data="importProgress({ url: @js(route('admin.imports.trail-network.status', $log->id)), initial: @js($log->progress()), editBase: @js(url('admin/routes')) })"
     x-init="start()" class="space-y-6">

    <div class="grid gap-4 sm:grid-cols-4">
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Πρόοδος</p><p class="mt-1 text-2xl font-semibold"><span x-text="p.processed"></span> / <span x-text="p.total"></span></p></div>
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Νέες διαδρομές</p><p class="mt-1 text-2xl font-semibold text-emerald-700" x-text="p.created"></p></div>
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Διπλότυπα</p><p class="mt-1 text-2xl font-semibold text-amber-600" x-text="p.skipped"></p></div>
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Σφάλματα</p><p class="mt-1 text-2xl font-semibold text-red-700" x-text="p.failed"></p></div>
    </div>

    <x-admin.card>
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <div class="flex items-center gap-2">
                <span class="a-badge" :class="badge()" x-text="label()"></span>
                <span class="text-zinc-500">Batch <code>{{ Str::limit($log->batch, 8, '') }}</code> · {{ $log->created_at->format('d/m/Y H:i') }} · {{ $log->user?->display_name ?? 'CLI' }}</span>
            </div>
            <span class="text-zinc-500" x-show="!p.finished" x-cloak>Ενημέρωση κάθε 3″…</span>
        </div>
        <div class="mt-3 h-2 overflow-hidden rounded-full bg-zinc-100">
            <div class="h-full bg-emerald-600 transition-all" :style="`width: ${p.percent}%`"></div>
        </div>
        <p class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-900" x-show="p.status === 'pending' && stalled" x-cloak>
            Η παρτίδα περιμένει στην ουρά. Βεβαιώσου ότι τρέχει worker: <code>php artisan queue:work</code>.
        </p>
        <p class="mt-3 rounded-md bg-red-50 p-3 text-sm text-red-800" x-show="p.error" x-cloak x-text="p.error"></p>
    </x-admin.card>

    <div class="a-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm">
                <thead class="bg-zinc-50 text-left text-xs font-medium tracking-wide text-zinc-500 uppercase">
                    <tr><th class="px-4 py-2.5">Αρχείο</th><th class="px-4 py-2.5">Αποτέλεσμα</th><th class="px-4 py-2.5">Διαδρομή</th><th class="px-4 py-2.5">km</th><th class="px-4 py-2.5">Προτάσεις / αιτία</th></tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    {{-- Server-rendered rows (no JS needed for finished imports) --}}
                    @foreach ((array) $log->results as $row)
                        <tr x-show="false" class="hover:bg-zinc-50" data-ssr>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ $row['file'] }}</td>
                            <td class="px-4 py-2.5">{{ $statusLabels[$row['status']] ?? $row['status'] }}</td>
                            <td class="px-4 py-2.5">
                                @if (! empty($row['route_id']))<a class="text-emerald-700 hover:underline" href="{{ route('admin.routes.edit', $row['route_id']) }}">#{{ $row['route_id'] }} {{ $row['title'] ?? '' }}</a>@else — @endif
                            </td>
                            <td class="px-4 py-2.5">{{ $row['distance_km'] ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-zinc-600">{{ $row['reason'] ?? '' }}</td>
                        </tr>
                    @endforeach
                    <template x-for="(r, i) in p.results" :key="i">
                        <tr class="hover:bg-zinc-50">
                            <td class="px-4 py-2.5 font-mono text-xs" x-text="r.file"></td>
                            <td class="px-4 py-2.5">
                                <span class="a-badge" :class="{ 'bg-emerald-100 text-emerald-800': r.status === 'created', 'bg-amber-100 text-amber-800': r.status === 'skipped', 'bg-red-100 text-red-800': r.status === 'failed' }"
                                      x-text="({ created: 'Δημιουργήθηκε', skipped: 'Διπλότυπο', failed: 'Σφάλμα' })[r.status] || r.status"></span>
                            </td>
                            <td class="px-4 py-2.5">
                                <template x-if="r.route_id"><a class="text-emerald-700 hover:underline" :href="`${editBase}/${r.route_id}`" x-text="`#${r.route_id} ${r.title || ''}`"></a></template>
                                <template x-if="!r.route_id"><span>—</span></template>
                            </td>
                            <td class="px-4 py-2.5" x-text="r.distance_km ?? '—'"></td>
                            <td class="px-4 py-2.5 text-zinc-600">
                                <template x-if="r.suggestions">
                                    <div class="flex flex-wrap gap-1">
                                        <template x-if="r.suggestions.region"><span class="a-badge bg-zinc-100 text-zinc-700" x-text="'Περιοχή: ' + r.suggestions.region"></span></template>
                                        <template x-if="r.suggestions.difficulty"><span class="a-badge bg-zinc-100 text-zinc-700" x-text="'Δυσκολία: ' + (difficulty[r.suggestions.difficulty] || r.suggestions.difficulty)"></span></template>
                                        <template x-for="l in (r.suggestions.landmarks || []).slice(0, 4)" :key="l"><span class="a-badge bg-sky-50 text-sky-800" x-text="l"></span></template>
                                    </div>
                                </template>
                                <p class="text-xs" x-show="r.reason" x-text="r.reason"></p>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <p class="px-4 py-10 text-center text-sm text-zinc-500" x-show="!p.results.length">Δεν έχει επεξεργαστεί κανένα αρχείο ακόμα.</p>
    </div>
</div>

@push('scripts')
<script>
    function importProgress({ url, initial, editBase }) {
        return {
            p: initial, editBase, stalled: false, timer: null, ticks: 0,
            difficulty: @js($difficultyLabels),
            start() {
                if (!this.p.finished) this.timer = setInterval(() => this.poll(), 3000);
            },
            async poll() {
                try {
                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (!res.ok) return;
                    const before = this.p.processed;
                    this.p = await res.json();
                    this.ticks = this.p.processed === before ? this.ticks + 1 : 0;
                    this.stalled = this.ticks >= 5;
                    if (this.p.finished) clearInterval(this.timer);
                } catch (e) { /* network hiccup: next tick */ }
            },
            label() { return ({ pending: 'Σε αναμονή', running: 'Σε εξέλιξη', done: 'Ολοκληρώθηκε', failed: 'Απέτυχε' })[this.p.status] || this.p.status; },
            badge() { return ({ pending: 'bg-zinc-100 text-zinc-700', running: 'bg-sky-100 text-sky-800', done: 'bg-emerald-100 text-emerald-800', failed: 'bg-red-100 text-red-800' })[this.p.status]; },
        };
    }
</script>
@endpush
@endsection
