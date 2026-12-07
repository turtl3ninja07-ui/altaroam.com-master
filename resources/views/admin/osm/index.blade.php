@extends('admin.layouts.app')

@section('title', 'OpenStreetMap')
@section('heading', 'OpenStreetMap')
@section('breadcrumb', 'Σύστημα / OpenStreetMap')
@section('actions')
    <a href="{{ route('admin.osm.refuges') }}" class="a-btn">Έλεγχος καταφυγίων
        @if ($counts['refuges_suggested'])<span class="a-badge bg-amber-500 text-zinc-900">{{ $counts['refuges_suggested'] }}</span>@endif
    </a>
    <a href="{{ route('admin.routes.index', ['origin' => 'osm']) }}" class="a-btn">OSM πρόχειρα</a>
@endsection

@section('content')
@php
    $statusTone = fn (?string $status) => match ($status) {
        'success' => 'bg-emerald-100 text-emerald-800',
        'failed' => 'bg-red-100 text-red-800',
        'running' => 'bg-sky-100 text-sky-800',
        'queued' => 'bg-amber-100 text-amber-800',
        default => 'bg-zinc-100 text-zinc-600',
    };
    $statusLabel = ['success' => 'ολοκληρώθηκε', 'failed' => 'απέτυχε', 'running' => 'εκτελείται', 'queued' => 'στην ουρά'];
    $summary = function (?\App\Models\OsmRun $run): array {
        if (! $run || ! is_array($run->stats)) {
            return [];
        }

        return collect($run->stats)->reject(fn ($v) => is_array($v))->all();
    };
@endphp

@if ($active)
    {{-- refresh while something is queued / running --}}
    <div x-data x-init="setTimeout(() => window.location.reload(), 15000)" class="mb-4 rounded-md border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
        Υπάρχει εργασία σε εξέλιξη — η σελίδα ανανεώνεται αυτόματα. Οι εργασίες εκτελούνται από τον queue worker (<code>php artisan queue:work</code>).
    </div>
@endif

<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <x-admin.stat label="Καταφύγια με θέση" :value="$counts['refuges_located'].' / '.$counts['refuges_total']" :href="route('admin.osm.refuges', ['filter' => 'all'])" />
    <x-admin.stat label="Προτάσεις καταφυγίων" :value="$counts['refuges_suggested']" :href="route('admin.osm.refuges')" :tone="$counts['refuges_suggested'] ? 'amber' : 'zinc'" />
    <x-admin.stat label="Σημεία νερού (OSM)" :value="$counts['water_osm']" :href="route('admin.water-points.index')" />
    <x-admin.stat label="Κορυφές & POIs" :value="$counts['pois']" />
    <x-admin.stat label="OSM πρόχειρες διαδρομές" :value="$counts['osm_drafts']" :href="route('admin.routes.index', ['origin' => 'osm'])" />
    <x-admin.stat label="Προστατευόμενες περιοχές" :value="$counts['protected_areas']" />
    <x-admin.stat label="Διαδρομές σε προστ. περιοχές" :value="$counts['protected_routes']" />
</div>

<div class="grid gap-4 lg:grid-cols-2">
    @foreach ($tasks as $key => [$class, $command, $label, $description])
        @php $run = $last[$key]; @endphp
        <x-admin.card :title="$label" :description="$description">
            <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
                <code class="rounded bg-zinc-100 px-1.5 py-0.5 text-xs">php artisan {{ $command }}</code>
                @if ($run)
                    <span class="a-badge {{ $statusTone($run->status) }}">{{ $statusLabel[$run->status] ?? $run->status }}</span>
                    @if ($run->dry_run)<span class="a-badge bg-zinc-100 text-zinc-600">dry run</span>@endif
                    <a href="{{ route('admin.osm.runs.show', $run) }}" class="text-zinc-500 underline">#{{ $run->id }} · {{ ($run->finished_at ?? $run->created_at)->diffForHumans() }}</a>
                @else
                    <span class="text-zinc-500">Δεν έχει εκτελεστεί ακόμη.</span>
                @endif
            </div>

            @if ($run && $run->status === 'failed' && $run->error)
                <p class="mb-3 rounded border border-red-200 bg-red-50 p-2 text-xs text-red-800">{{ \Illuminate\Support\Str::limit($run->error, 300) }}</p>
            @endif
            @if ($stats = $summary($run))
                <dl class="mb-4 grid grid-cols-3 gap-2 text-xs">
                    @foreach ($stats as $name => $value)
                        <div class="rounded bg-zinc-50 px-2 py-1.5"><dt class="text-zinc-500">{{ str_replace('_', ' ', $name) }}</dt><dd class="font-semibold text-zinc-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @endif

            <form method="POST" action="{{ route('admin.osm.run', $key) }}" class="flex flex-wrap items-end gap-3 border-t border-zinc-100 pt-4" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                @if (in_array($key, ['water', 'pois'], true))
                    <div class="min-w-48 flex-1">
                        <label class="a-label" for="route-{{ $key }}">Διαδρομή</label>
                        <select id="route-{{ $key }}" name="route" class="a-input">
                            <option value="">Όλες οι δημοσιευμένες με GPX ({{ $routes->count() }})</option>
                            @foreach ($routes as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach
                        </select>
                    </div>
                    <div class="w-28">
                        <label class="a-label" for="buffer-{{ $key }}">Buffer (μ.)</label>
                        <input id="buffer-{{ $key }}" type="number" name="buffer" min="10" max="5000" class="a-input"
                               placeholder="{{ $key === 'water' ? config('services.overpass.water_buffer') : config('services.overpass.poi_buffer') }}">
                    </div>
                @elseif ($key === 'trails')
                    <fieldset>
                        <legend class="a-label">Δίκτυα</legend>
                        <div class="flex gap-3 text-sm">
                            @foreach ($networks as $network)
                                <label class="flex items-center gap-1"><input type="checkbox" name="network[]" value="{{ $network }}" class="rounded border-zinc-300"> {{ $network }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="w-24">
                        <label class="a-label" for="limit-trails">Όριο</label>
                        <input id="limit-trails" type="number" name="limit" min="1" max="1000" class="a-input" placeholder="—">
                    </div>
                @elseif ($key === 'protected-areas')
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="tag_only" value="1" class="rounded border-zinc-300"> Μόνο σήμανση διαδρομών (χωρίς λήψη)</label>
                @endif
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="dry_run" value="1" class="rounded border-zinc-300"> Dry run</label>
                <button class="a-btn a-btn-primary ml-auto" :disabled="busy" @disabled($run && $run->isActive() && $run->created_at->gt(now()->subHours(3)))>
                    <span x-show="!busy">Εκτέλεση</span><span x-show="busy" x-cloak>Αποστολή…</span>
                </button>
            </form>
        </x-admin.card>
    @endforeach
</div>

<x-admin.card title="Ιστορικό εκτελέσεων" class="mt-6">
    @if ($runs->isEmpty())
        <p class="text-sm text-zinc-500">Καμία εκτέλεση ακόμη.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-xs text-zinc-500 uppercase">
                    <tr><th class="py-2 pr-3">#</th><th class="pr-3">Εργασία</th><th class="pr-3">Κατάσταση</th><th class="pr-3">Από</th><th class="pr-3">Έναρξη</th><th class="pr-3">Διάρκεια</th><th>Αποτέλεσμα</th></tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($runs as $item)
                        <tr>
                            <td class="py-2 pr-3"><a class="underline" href="{{ route('admin.osm.runs.show', $item) }}">{{ $item->id }}</a></td>
                            <td class="pr-3">{{ $tasks[$item->task][2] ?? $item->task }}</td>
                            <td class="pr-3"><span class="a-badge {{ $statusTone($item->status) }}">{{ $statusLabel[$item->status] ?? $item->status }}</span>@if ($item->dry_run) <span class="a-badge bg-zinc-100 text-zinc-600">dry</span>@endif</td>
                            <td class="pr-3 text-zinc-500">{{ $item->triggered_by === 'admin' ? ($item->user?->display_name ?? 'admin') : 'CLI' }}</td>
                            <td class="pr-3 text-zinc-500">{{ ($item->started_at ?? $item->created_at)->format('d/m H:i') }}</td>
                            <td class="pr-3 text-zinc-500">{{ $item->started_at && $item->finished_at ? $item->started_at->diffInSeconds($item->finished_at, true).' s' : '—' }}</td>
                            <td class="text-xs text-zinc-600">{{ \Illuminate\Support\Str::limit(collect($summary($item))->map(fn ($v, $k) => "{$k}: {$v}")->implode(' · '), 140) ?: ($item->error ? \Illuminate\Support\Str::limit($item->error, 100) : '—') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-admin.card>

<p class="mt-4 text-xs text-zinc-500">
    Δεδομένα © <a class="underline" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a>, άδεια ODbL — η απόδοση εμφανίζεται παντού όπου προβάλλονται.
    Endpoint: <code>{{ config('services.overpass.url') }}</code> · cache {{ round(config('services.overpass.cache_ttl') / 3600) }} ώρες.
</p>
@endsection
