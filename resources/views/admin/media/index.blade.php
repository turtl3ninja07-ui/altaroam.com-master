@extends('admin.layouts.app')

@section('title', 'Media')
@section('heading', 'Βιβλιοθήκη media')
@section('breadcrumb', 'Media')

@section('content')
<x-admin.card class="mb-6">
    <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
        @csrf
        <input type="file" name="files[]" multiple required class="text-sm file:mr-3 file:rounded file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5">
        <button class="a-btn a-btn-primary">Ανέβασμα</button>
        <p class="a-help">Εικόνες, PDF, GPX έως 20 MB. Αποθηκεύονται στο /storage/uploads/YYYY/MM/.</p>
    </form>
</x-admin.card>

<x-admin.toolbar :filters="['type' => ['label' => 'Τύπος', 'options' => ['image' => 'Εικόνες', 'other' => 'Άλλα αρχεία']]]" placeholder="Αναζήτηση σε τίτλο / path / alt…" />

<div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
    @forelse ($items as $media)
        @php($isImage = str_starts_with((string) $media->mime, 'image/'))
        <div class="a-card overflow-hidden" x-data="{ open: false }">
            <button type="button" class="block w-full" @click="open = true">
                @if ($isImage)
                    <img src="{{ app(\App\Http\Controllers\Admin\MediaController::class)->thumb($media) }}" alt="{{ $media->alt }}" loading="lazy" class="aspect-square w-full bg-zinc-100 object-cover">
                @else
                    <div class="flex aspect-square w-full items-center justify-center bg-zinc-100 font-mono text-xs text-zinc-500">{{ strtoupper(pathinfo($media->path, PATHINFO_EXTENSION)) }}</div>
                @endif
            </button>
            <div class="truncate px-2 py-1.5 text-xs" title="{{ $media->path }}">#{{ $media->id }} · {{ $media->title ?: basename($media->path) }}</div>

            <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="open = false">
                <div class="absolute inset-0 bg-black/40" @click="open = false"></div>
                <div class="relative grid max-h-[90vh] w-full max-w-3xl gap-4 overflow-y-auto rounded-xl bg-white p-5 shadow-xl md:grid-cols-2">
                    <div>
                        @if ($isImage)<img src="{{ upload_url($media->path) }}" alt="" class="w-full rounded border">@endif
                        <dl class="mt-3 space-y-1 text-xs text-zinc-600">
                            <div><dt class="inline font-medium">Path:</dt> <dd class="inline break-all">{{ $media->path }}</dd></div>
                            <div><dt class="inline font-medium">Τύπος:</dt> <dd class="inline">{{ $media->mime }}</dd></div>
                            @if ($media->width)<div><dt class="inline font-medium">Διαστάσεις:</dt> <dd class="inline">{{ $media->width }}×{{ $media->height }}</dd></div>@endif
                            @if ($media->size)<div><dt class="inline font-medium">Μέγεθος:</dt> <dd class="inline">{{ number_format($media->size / 1024, 0) }} KB</dd></div>@endif
                        </dl>
                        <div class="mt-2 flex gap-1" x-data="copyText(@js(upload_url($media->path)))">
                            <input readonly class="a-input text-xs" value="{{ upload_url($media->path) }}">
                            <button type="button" class="a-btn a-btn-sm" @click="copy()" x-text="copied ? '✓' : 'Copy'"></button>
                        </div>
                    </div>
                    <div class="space-y-3">
                        <form method="POST" action="{{ route('admin.media.update', $media) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <div><label class="a-label">Τίτλος</label><input name="title" value="{{ $media->title }}" class="a-input"></div>
                            <div><label class="a-label">Alt</label><input name="alt" value="{{ $media->alt }}" class="a-input"></div>
                            <div><label class="a-label">Λεζάντα</label><textarea name="caption" rows="2" class="a-input">{{ $media->caption }}</textarea></div>
                            <button class="a-btn a-btn-primary">Αποθήκευση</button>
                        </form>
                        <x-admin.delete-button :action="route('admin.media.destroy', $media)" message="Το αρχείο θα διαγραφεί από τον δίσκο. Σελίδες που το χρησιμοποιούν θα δείχνουν σπασμένη εικόνα." />
                        <button type="button" class="a-btn" @click="open = false">Κλείσιμο</button>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <p class="col-span-full py-10 text-center text-sm text-zinc-500">Δεν βρέθηκαν αρχεία.</p>
    @endforelse
</div>
<div class="mt-4">{{ $items->links() }}</div>
@endsection
