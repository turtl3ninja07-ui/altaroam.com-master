@extends('admin.layouts.app')

@section('title', 'AI EcoSystem Builder')
@section('heading', 'AI EcoSystem Page Builder')
@section('breadcrumb', 'AI εργαλεία / EcoSystem Builder')
@section('actions')
    <span @class(['a-badge', 'bg-emerald-100 text-emerald-800' => $ai->isConfigured(), 'bg-red-100 text-red-800' => ! $ai->isConfigured()])>
        {{ $ai->isConfigured() ? $ai->label().' · Ready' : 'API key missing' }}
    </span>
@endsection

@section('content')
@php
    $step = $scan ? 2 : 1;
@endphp
<ol class="mb-6 flex gap-2 text-sm">
    @foreach ([1 => 'Website', 2 => 'Review', 3 => 'Draft'] as $n => $label)
        <li @class(['flex items-center gap-2 rounded-full px-3 py-1', 'bg-emerald-700 text-white' => $step === $n, 'bg-zinc-100 text-zinc-500' => $step !== $n])>
            <span class="font-semibold">{{ $n }}</span> {{ $label }}
        </li>
    @endforeach
</ol>

@unless ($ai->isConfigured())
    <div class="mb-6 rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
        <p class="font-semibold">Δεν έχει ρυθμιστεί πάροχος AI.</p>
        <p class="mt-1">Όρισε <code>OPENAI_API_KEY</code> (και προαιρετικά <code>OPENAI_MODEL</code>) ή <code>GEMINI_API_KEY</code> / <code>GEMINI_MODEL</code> στο <code>.env</code> του server. Τα κλειδιά δεν αποθηκεύονται στη βάση.</p>
    </div>
@endunless

<x-admin.card title="1 · Website φορέα">
    <form method="POST" action="{{ route('admin.ai.ecosystem.scan') }}" class="flex flex-wrap items-end gap-3" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        <div class="min-w-64 flex-1">
            <label for="url" class="a-label">URL</label>
            <input id="url" type="url" name="url" value="{{ old('url', $scan['website'] ?? '') }}" required placeholder="https://…" class="a-input">
        </div>
        <button class="a-btn a-btn-primary" :disabled="busy || {{ $ai->isConfigured() ? 'false' : 'true' }}" @disabled(! $ai->isConfigured())>
            <span x-show="!busy">Analyze website</span><span x-show="busy" x-cloak>Ανάλυση… (έως 2–3 λεπτά)</span>
        </button>
    </form>
    <p class="a-help mt-2">Σαρώνει μόνο δημόσιες σελίδες του ίδιου domain. Δεν δημοσιεύει τίποτα.</p>
</x-admin.card>

@if ($scan)
    <form method="POST" action="{{ route('admin.ai.ecosystem.create') }}" class="mt-6 space-y-4">
        @csrf
        <x-admin.card title="2 · Review" description="Επίλεξε ποια πεδία θα περάσουν στο draft. Τα πεδία με χαμηλή βεβαιότητα θέλουν έλεγχο.">
            <div class="divide-y divide-zinc-100">
                @foreach ($fields as $key => $label)
                    @php
                        $item = $scan['profile'][$key] ?? null;
                        $isArray = in_array($key, $arrayFields, true);
                        $value = $isArray ? (empty($item) ? '' : json_encode($item, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : (string) ($item['value'] ?? '');
                        $confidence = $isArray ? (int) ($item[0]['confidence'] ?? 0) : (int) ($item['confidence'] ?? 0);
                        $source = $isArray ? ($item[0]['source_url'] ?? '') : ($item['source_url'] ?? '');
                        [$badge, $tone] = $confidence >= 75 ? ['high', 'bg-emerald-100 text-emerald-800'] : ($confidence >= 45 ? ['mid', 'bg-amber-100 text-amber-800'] : ['low', 'bg-red-100 text-red-800']);
                    @endphp
                    <div class="grid gap-2 py-3 sm:grid-cols-[12rem_1fr]">
                        <label class="flex items-start gap-2 text-sm font-medium">
                            <input type="checkbox" name="include[]" value="{{ $key }}" @checked($value !== '') class="mt-0.5 rounded border-zinc-300 text-emerald-700">
                            <span>{{ $label }}<br><span class="a-badge {{ $tone }}">{{ $badge }} · {{ $confidence }}</span></span>
                        </label>
                        <div>
                            @if ($isArray || in_array($key, $textareas, true))
                                <textarea name="value[{{ $key }}]" rows="{{ $isArray ? 6 : 4 }}" @class(['a-input', 'font-mono text-xs' => $isArray])>{{ $value }}</textarea>
                            @else
                                <input name="value[{{ $key }}]" value="{{ $value }}" class="a-input">
                            @endif
                            <p class="a-help">{!! $source ? 'Πηγή: <a class="underline" target="_blank" rel="noopener" href="'.e($source).'">'.e($source).'</a>' : 'Δεν βρέθηκε σαφής πηγή' !!}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-admin.card>

        <x-admin.card title="Σελίδες που αναλύθηκαν">
            <ul class="list-disc pl-5 text-sm">
                @foreach ($scan['pages'] ?? [] as $page)<li><a href="{{ $page }}" target="_blank" rel="noopener" class="underline">{{ $page }}</a></li>@endforeach
            </ul>
        </x-admin.card>

        <div class="flex items-center gap-3">
            <button class="a-btn a-btn-primary">3 · Δημιουργία draft</button>
            <p class="a-help">Δημιουργείται πρόχειρο προφίλ EcoSystem για τελικό έλεγχο.</p>
        </div>
    </form>
@endif
@endsection
