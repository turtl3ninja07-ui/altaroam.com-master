@extends('admin.layouts.app')

@section('title', 'Καταφύγια · OpenStreetMap')
@section('heading', 'Συντεταγμένες καταφυγίων')
@section('breadcrumb')
    <a href="{{ route('admin.osm.index') }}" class="underline">OpenStreetMap</a> / Καταφύγια
@endsection
@section('actions')
    <x-admin.post-button :action="route('admin.osm.run', 'refuges')" label="Νέα αντιστοίχιση (ουρά)" />
@endsection

@php
    $osmLink = fn (string $type, int|string $id) => "https://www.openstreetmap.org/{$type}/{$id}";
    $mapLink = fn ($lat, $lng) => sprintf('https://www.openstreetmap.org/?mlat=%1$.6F&mlon=%2$.6F#map=15/%1$.6F/%2$.6F', $lat, $lng);
    $scoreTone = fn (int $score) => $score >= 75 ? 'bg-emerald-100 text-emerald-800' : ($score >= 55 ? 'bg-amber-100 text-amber-800' : 'bg-zinc-100 text-zinc-600');
@endphp

@section('content')
<nav class="mb-4 flex flex-wrap gap-2 text-sm">
    @foreach ($filters as $key => $label)
        <a href="{{ route('admin.osm.refuges', ['filter' => $key]) }}"
           @class(['rounded-full px-3 py-1', 'bg-emerald-700 text-white' => $filter === $key, 'bg-zinc-100 text-zinc-600 hover:bg-zinc-200' => $filter !== $key])>
            {{ $label }} <span class="opacity-70">{{ $counts[$key] }}</span>
        </a>
    @endforeach
</nav>

<p class="mb-4 text-sm text-zinc-500">
    Οι αυτόματες αντιστοιχίσεις (σκορ ≥ {{ \App\Services\Osm\Tasks\RefugeCoordinates::AUTO_SCORE }}) παίρνουν συντεταγμένες αμέσως· οι υπόλοιπες περιμένουν έλεγχο εδώ.
    Οι χειροκίνητες και οι ελεγμένες συντεταγμένες δεν αλλάζουν ποτέ από το import.
</p>

@forelse ($refuges as $refuge)
    @php $candidates = \App\Http\Controllers\Admin\OsmController::candidates($refuge); @endphp
    <x-admin.card class="mb-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <a href="{{ route('admin.refuges.edit', $refuge->id) }}" class="font-semibold hover:underline">{{ $refuge->title }}</a>
                <p class="text-xs text-zinc-500">
                    {{ $refuge->mountain ?: '—' }} · {{ $refuge->location ?: '—' }} · {{ $refuge->elevation_m ? $refuge->elevation_m.' μ.' : '—' }} · {{ $refuge->region?->name ?? $refuge->region_name }}
                </p>
            </div>
            <div class="text-right text-xs">
                @if ($refuge->latitude !== null)
                    <a href="{{ $mapLink($refuge->latitude, $refuge->longitude) }}" target="_blank" rel="noopener" class="font-mono underline">{{ round($refuge->latitude, 5) }}, {{ round($refuge->longitude, 5) }}</a>
                    <div class="mt-1 flex flex-wrap justify-end gap-1">
                        <span class="a-badge bg-sky-100 text-sky-800">{{ $refuge->coordinates_source }}</span>
                        @if ($refuge->osm_match_score)<span class="a-badge {{ $scoreTone($refuge->osm_match_score) }}">σκορ {{ $refuge->osm_match_score }}</span>@endif
                        @if ($refuge->coordinates_reviewed_at)<span class="a-badge bg-emerald-100 text-emerald-800">ελέγχθηκε</span>@endif
                        @if ($refuge->osm_id)<a class="underline" href="{{ $osmLink($refuge->osm_type, $refuge->osm_id) }}" target="_blank" rel="noopener">{{ $refuge->osm_type }}/{{ $refuge->osm_id }}</a>@endif
                    </div>
                @else
                    <span class="a-badge bg-zinc-100 text-zinc-600">χωρίς συντεταγμένες</span>
                @endif
            </div>
        </div>

        @if ($refuge->coordinates_source === 'osm' && ! $refuge->coordinates_reviewed_at)
            <div class="mt-3 flex flex-wrap gap-2">
                <x-admin.post-button :action="route('admin.osm.refuges.accept', $refuge->id)" label="✓ Επιβεβαίωση αντιστοίχισης" style="a-btn-primary" small :fields="['candidate' => $refuge->osm_type.'/'.$refuge->osm_id]" />
                <x-admin.post-button :action="route('admin.osm.refuges.reject', $refuge->id)" label="✕ Λάθος αντιστοίχιση" style="text-red-700" small :fields="['candidate' => $refuge->osm_type.'/'.$refuge->osm_id]" />
            </div>
        @endif

        @if ($candidates)
            <table class="mt-3 w-full text-left text-sm">
                <thead class="text-xs text-zinc-500 uppercase"><tr><th class="py-1 pr-3">Πρόταση OSM</th><th class="pr-3">Σκορ</th><th class="pr-3">Υψόμ.</th><th class="pr-3">Βουνό</th><th></th></tr></thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($candidates as $candidate)
                        <tr>
                            <td class="py-2 pr-3">
                                <span class="font-medium">{{ $candidate['name'] }}</span>
                                <span class="text-xs text-zinc-500">{{ $candidate['kind'] }}</span><br>
                                <a class="text-xs underline" href="{{ $osmLink($candidate['osm_type'], $candidate['osm_id']) }}" target="_blank" rel="noopener">{{ $candidate['key'] }}</a>
                                · <a class="text-xs underline" href="{{ $mapLink($candidate['lat'], $candidate['lng']) }}" target="_blank" rel="noopener">χάρτης</a>
                            </td>
                            <td class="pr-3"><span class="a-badge {{ $scoreTone((int) $candidate['score']) }}">{{ $candidate['score'] }}</span> <span class="text-xs text-zinc-500">όνομα {{ round($candidate['name_score'] * 100) }}%</span></td>
                            <td class="pr-3 text-xs">{{ $candidate['ele'] ?? '—' }}{{ $candidate['ele_diff'] !== null ? ' (Δ '.$candidate['ele_diff'].')' : '' }}</td>
                            <td class="pr-3 text-xs">{{ $candidate['mountain_km'] !== null ? $candidate['mountain_km'].' km' : '—' }}</td>
                            <td class="text-right whitespace-nowrap">
                                <x-admin.post-button :action="route('admin.osm.refuges.accept', $refuge->id)" label="✓ Αποδοχή" style="a-btn-primary" small :fields="['candidate' => $candidate['key']]" />
                                <x-admin.post-button :action="route('admin.osm.refuges.reject', $refuge->id)" label="✕" style="text-red-700" small :fields="['candidate' => $candidate['key']]" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <form method="POST" action="{{ route('admin.osm.refuges.manual', $refuge->id) }}" class="mt-3 flex flex-wrap items-end gap-2 border-t border-zinc-100 pt-3">
            @csrf
            <div class="w-36"><label class="a-label" for="lat-{{ $refuge->id }}">Lat</label><input id="lat-{{ $refuge->id }}" name="latitude" inputmode="decimal" class="a-input" placeholder="38.12345" value="{{ $refuge->coordinates_source === 'manual' ? $refuge->latitude : '' }}"></div>
            <div class="w-36"><label class="a-label" for="lng-{{ $refuge->id }}">Lng</label><input id="lng-{{ $refuge->id }}" name="longitude" inputmode="decimal" class="a-input" placeholder="22.12345" value="{{ $refuge->coordinates_source === 'manual' ? $refuge->longitude : '' }}"></div>
            <button class="a-btn a-btn-sm">Χειροκίνητες συντεταγμένες</button>
            @if ($refuge->latitude !== null)
                <x-admin.post-button :action="route('admin.osm.refuges.reset', $refuge->id)" label="Καθαρισμός" small style="text-zinc-600" confirm="Να καθαριστούν οι συντεταγμένες;" />
            @endif
        </form>
    </x-admin.card>
@empty
    <x-admin.card><p class="text-sm text-zinc-500">Κανένα καταφύγιο σε αυτή την κατηγορία.</p></x-admin.card>
@endforelse

<div class="mt-4">{{ $refuges->links() }}</div>

<p class="mt-4 text-xs text-zinc-500">Δεδομένα © <a class="underline" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a> (ODbL).</p>
@endsection
