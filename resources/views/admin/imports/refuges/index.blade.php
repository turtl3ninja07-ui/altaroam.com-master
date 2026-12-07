@extends('admin.layouts.app')

@section('title', 'Καταφύγια CSV')
@section('heading', 'Καταφύγια · CSV εισαγωγή / εξαγωγή')
@section('breadcrumb', 'Εισαγωγές / Καταφύγια CSV')
@section('actions')
    <a href="{{ route('admin.refuges.index') }}" class="a-btn">Καταφύγια</a>
    <a href="{{ route('admin.imports.refuges.export') }}" class="a-btn a-btn-primary">⇩ Εξαγωγή CSV</a>
@endsection

@section('content')
<div class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <x-admin.card title="Εισαγωγή CSV" description="Βήμα 1: ανέβασε το CSV — θα δεις προεπισκόπηση αλλαγών πριν εφαρμοστεί οτιδήποτε.">
            <form method="POST" action="{{ route('admin.imports.refuges.preview') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label class="a-label" for="csv">Αρχείο CSV (UTF-8, κόμμα ή ερωτηματικό)</label>
                    <input id="csv" type="file" name="csv" accept=".csv,text/csv" required class="block text-sm file:mr-2 file:rounded file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5">
                </div>
                <div class="space-y-2 text-sm">
                    <label class="flex items-start gap-2">
                        <input type="checkbox" name="clear" value="1" class="mt-0.5">
                        <span><strong>Καθαρισμός τιμών από κενά κελιά.</strong> <span class="text-zinc-500">Χωρίς αυτό, τα κενά κελιά αγνοούνται και οι υπάρχουσες τιμές μένουν ως έχουν. Τίτλος, slug και κατάσταση δεν καθαρίζονται ποτέ.</span></span>
                    </label>
                    <label class="flex items-start gap-2">
                        <input type="checkbox" name="create_regions" value="1" class="mt-0.5">
                        <span><strong>Δημιουργία νέων περιοχών</strong> όταν η στήλη <code>region</code> δεν αντιστοιχεί σε υπάρχουσα. <span class="text-zinc-500">Αλλιώς η γραμμή αναφέρεται ως σφάλμα.</span></span>
                    </label>
                </div>
                <button class="a-btn a-btn-primary">Προεπισκόπηση αλλαγών</button>
            </form>
        </x-admin.card>

        <x-admin.card title="Μορφή αρχείου">
            <p class="text-sm text-zinc-700">Στήλες (με αυτή τη σειρά στην εξαγωγή):</p>
            <p class="mt-2 flex flex-wrap gap-1">
                @foreach ($headers as $h)<code class="a-badge bg-zinc-100 text-zinc-800">{{ $h }}</code>@endforeach
            </p>
            <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-zinc-600">
                <li>Αντιστοίχιση: πρώτα <code>id</code>, μετά <code>slug</code>, μετά τίτλος (χωρίς τόνους/πεζά-κεφαλαία). Γραμμές χωρίς αντιστοίχιση γίνονται νέα καταφύγια (πρόχειρα, εκτός αν δοθεί <code>status</code>).</li>
                <li><code>region</code>: slug ή όνομα περιοχής καταφυγίων.</li>
                <li><code>status</code>: published / draft / pending / private. <code>notes</code> = λειτουργία (π.χ. «ΔΕΝ ΛΕΙΤΟΥΡΓΕΙ»).</li>
                <li>Στήλες που λείπουν από το αρχείο δεν αγγίζονται.</li>
            </ul>
        </x-admin.card>
    </div>

    <x-admin.card title="Ιστορικό εισαγωγών">
        @forelse ($logs as $log)
            <div class="border-b border-zinc-100 py-2 text-sm last:border-0">
                <div class="flex items-center justify-between gap-2">
                    <span class="truncate font-medium">{{ $log->file_name ?? 'CSV' }}</span>
                    <span class="text-xs text-zinc-500">{{ $log->origin }}</span>
                </div>
                <p class="mt-0.5 text-xs text-zinc-500">
                    {{ $log->created_at->format('d/m/Y H:i') }} · {{ $log->user?->display_name ?? 'CLI' }} ·
                    {{ $log->created_count }} νέα / {{ $log->updated_count }} αλλαγές / {{ $log->unchanged_count }} ίδια / {{ $log->failed_count }} σφάλματα
                </p>
            </div>
        @empty
            <p class="text-sm text-zinc-500">Καμία εισαγωγή ακόμα.</p>
        @endforelse
    </x-admin.card>
</div>
@endsection
