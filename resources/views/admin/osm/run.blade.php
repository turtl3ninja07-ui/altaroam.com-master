@extends('admin.layouts.app')

@section('title', 'OSM run #'.$run->id)
@section('heading', 'Εκτέλεση #'.$run->id.' · '.($task[2] ?? $run->task))
@section('breadcrumb')
    <a href="{{ route('admin.osm.index') }}" class="underline">OpenStreetMap</a> / #{{ $run->id }}
@endsection

@section('content')
@if ($run->isActive())
    <div x-data x-init="setTimeout(() => window.location.reload(), 10000)" class="mb-4 rounded-md border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
        Κατάσταση: {{ $run->status }} — η σελίδα ανανεώνεται αυτόματα.
    </div>
@endif

<div class="grid gap-4 lg:grid-cols-[22rem_1fr]">
    <x-admin.card title="Στοιχεία">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between gap-3"><dt class="text-zinc-500">Κατάσταση</dt><dd class="font-medium">{{ $run->status }}{{ $run->dry_run ? ' (dry run)' : '' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-zinc-500">Εντολή</dt><dd><code class="text-xs">{{ $task[1] ?? '—' }}</code></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-zinc-500">Από</dt><dd>{{ $run->triggered_by === 'admin' ? ($run->user?->display_name ?? 'admin') : 'CLI' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-zinc-500">Έναρξη</dt><dd>{{ $run->started_at?->format('d/m/Y H:i:s') ?? '—' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-zinc-500">Λήξη</dt><dd>{{ $run->finished_at?->format('d/m/Y H:i:s') ?? '—' }}</dd></div>
            <div><dt class="text-zinc-500">Επιλογές</dt><dd><code class="text-xs break-all">{{ json_encode($run->options, JSON_UNESCAPED_UNICODE) }}</code></dd></div>
        </dl>
        @if ($run->error)
            <p class="mt-4 rounded border border-red-200 bg-red-50 p-2 text-xs text-red-800">{{ $run->error }}</p>
        @endif
    </x-admin.card>

    <x-admin.card title="Αποτελέσματα">
        @if (is_array($run->stats))
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($run->stats as $name => $value)
                    <div @class(['rounded bg-zinc-50 px-3 py-2', 'sm:col-span-2' => is_array($value)])>
                        <dt class="text-xs text-zinc-500">{{ str_replace('_', ' ', $name) }}</dt>
                        <dd class="font-medium">
                            @if (is_array($value))
                                @if (! $value)
                                    —
                                @elseif (array_is_list($value))
                                    <ul class="list-disc pl-5 text-xs font-normal">@foreach ($value as $line)<li>{{ $line }}</li>@endforeach</ul>
                                @else
                                    <ul class="text-xs font-normal">@foreach ($value as $k => $v)<li><span class="text-zinc-500">{{ $k }}:</span> {{ is_array($v) ? json_encode($v) : $v }}</li>@endforeach</ul>
                                @endif
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        @else
            <p class="text-sm text-zinc-500">Δεν υπάρχουν ακόμη αποτελέσματα.</p>
        @endif
    </x-admin.card>
</div>

<x-admin.card title="Log" class="mt-4">
    <pre class="max-h-[32rem] overflow-auto rounded bg-zinc-900 p-3 text-xs leading-relaxed text-zinc-100">{{ $run->log ?: '—' }}</pre>
</x-admin.card>
@endsection
