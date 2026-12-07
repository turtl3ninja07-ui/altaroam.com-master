@extends('admin.layouts.app')

@section('title', 'Προεπισκόπηση CSV καταφυγίων')
@section('heading', 'Προεπισκόπηση · '.$fileName)
@section('breadcrumb')
    <a href="{{ route('admin.imports.refuges.index') }}" class="hover:text-zinc-900">Εισαγωγές / Καταφύγια CSV</a> / Προεπισκόπηση
@endsection

@section('content')
@php
    $c = $preview['counts'];
    $show = function ($field, $value) use ($regionNames) {
        if ($value === null || $value === '') return '∅';
        if ($field === 'refuge_region_id') return is_string($value) && str_starts_with($value, 'new:') ? 'νέα: '.substr($value, 4) : ($regionNames[$value] ?? '#'.$value);
        return (string) $value;
    };
    $tones = ['new' => 'bg-emerald-100 text-emerald-800', 'changed' => 'bg-sky-100 text-sky-800', 'unchanged' => 'bg-zinc-100 text-zinc-600', 'error' => 'bg-red-100 text-red-800'];
    $labels = ['new' => 'Νέο', 'changed' => 'Αλλαγές', 'unchanged' => 'Αμετάβλητο', 'error' => 'Σφάλμα'];
@endphp
<div class="space-y-6" x-data="{ filter: 'pending' }">
    <div class="grid gap-4 sm:grid-cols-4">
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Νέα</p><p class="mt-1 text-2xl font-semibold text-emerald-700">{{ $c['new'] }}</p></div>
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Με αλλαγές</p><p class="mt-1 text-2xl font-semibold text-sky-700">{{ $c['changed'] }}</p></div>
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Αμετάβλητα</p><p class="mt-1 text-2xl font-semibold">{{ $c['unchanged'] }}</p></div>
        <div class="a-card p-4"><p class="text-xs font-medium text-zinc-500 uppercase">Σφάλματα</p><p class="mt-1 text-2xl font-semibold text-red-700">{{ $c['errors'] }}</p></div>
    </div>

    @if ($preview['unknown_regions'])
        <div @class(['rounded-md border p-3 text-sm', 'border-amber-200 bg-amber-50 text-amber-900' => $createRegions, 'border-red-200 bg-red-50 text-red-800' => ! $createRegions])>
            {{ $createRegions ? 'Θα δημιουργηθούν νέες περιοχές:' : 'Άγνωστες περιοχές (οι γραμμές τους δεν θα εφαρμοστούν):' }}
            <strong>{{ implode(', ', $preview['unknown_regions']) }}</strong>
        </div>
    @endif

    <x-admin.card>
        <form method="POST" action="{{ route('admin.imports.refuges.apply') }}" class="flex flex-wrap items-center justify-between gap-3">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="file_name" value="{{ $fileName }}">
            <input type="hidden" name="clear" value="{{ $clear ? 1 : 0 }}">
            <input type="hidden" name="create_regions" value="{{ $createRegions ? 1 : 0 }}">
            <p class="text-sm text-zinc-600">
                Κενά κελιά: <strong>{{ $clear ? 'καθαρίζουν τις τιμές' : 'αγνοούνται' }}</strong> ·
                Νέες περιοχές: <strong>{{ $createRegions ? 'επιτρέπονται' : 'όχι' }}</strong>.
                Οι γραμμές με σφάλμα παραλείπονται.
            </p>
            <div class="flex gap-2">
                <a href="{{ route('admin.imports.refuges.index') }}" class="a-btn">Ακύρωση</a>
                <button class="a-btn a-btn-primary" @disabled($c['new'] + $c['changed'] === 0)>Εφαρμογή {{ $c['new'] + $c['changed'] }} αλλαγών</button>
            </div>
        </form>
    </x-admin.card>

    <div class="flex flex-wrap gap-2 text-sm">
        <button type="button" class="a-btn a-btn-sm" :class="filter === 'pending' && 'border-emerald-700 bg-emerald-50 text-emerald-800'" @click="filter = 'pending'">Αλλαγές & σφάλματα</button>
        <button type="button" class="a-btn a-btn-sm" :class="filter === 'all' && 'border-emerald-700 bg-emerald-50 text-emerald-800'" @click="filter = 'all'">Όλες οι γραμμές</button>
    </div>

    <x-admin.table>
        <x-slot:head>
            <th class="px-4 py-2.5 text-left text-xs font-medium text-zinc-500 uppercase">Γραμμή</th>
            <th class="px-4 py-2.5 text-left text-xs font-medium text-zinc-500 uppercase">Ενέργεια</th>
            <th class="px-4 py-2.5 text-left text-xs font-medium text-zinc-500 uppercase">Καταφύγιο</th>
            <th class="px-4 py-2.5 text-left text-xs font-medium text-zinc-500 uppercase">Αλλαγές / σφάλματα</th>
        </x-slot:head>
        @foreach ($preview['rows'] as $row)
            <tr class="align-top hover:bg-zinc-50" @if ($row['action'] === 'unchanged') x-show="filter === 'all'" @endif>
                <td class="px-4 py-2.5 text-zinc-500">{{ $row['line'] }}</td>
                <td class="px-4 py-2.5"><span class="a-badge {{ $tones[$row['action']] }}">{{ $labels[$row['action']] }}</span></td>
                <td class="px-4 py-2.5">
                    @if ($row['refuge_id'])
                        <a href="{{ route('admin.refuges.edit', $row['refuge_id']) }}" class="font-medium hover:text-emerald-700">#{{ $row['refuge_id'] }} {{ $row['title'] }}</a>
                        <span class="text-xs text-zinc-400">({{ $row['matched_by'] }})</span>
                    @else
                        {{ $row['title'] ?: '—' }}
                    @endif
                </td>
                <td class="px-4 py-2.5">
                    @foreach ($row['errors'] as $error)<p class="text-red-700">{{ $error }}</p>@endforeach
                    @if (! $row['errors'])
                        @foreach ($row['changes'] as $field => $change)
                            <p class="text-xs">
                                <span class="font-medium text-zinc-700">{{ \App\Services\Imports\RefugeCsv::label($field) }}:</span>
                                @if ($row['action'] === 'changed')<span class="text-zinc-400 line-through">{{ $show($field, $change['old']) }}</span> → @endif
                                <span class="text-zinc-900">{{ $show($field, $change['new']) }}</span>
                            </p>
                        @endforeach
                    @endif
                </td>
            </tr>
        @endforeach
    </x-admin.table>
</div>
@endsection
