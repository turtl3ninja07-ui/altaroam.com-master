{{-- Image field: keeps a Media id, lets you upload a new file ({name}__upload) or pick from the library --}}
@props(['name', 'value' => null, 'id' => null])
@php
    $media = $value ? \App\Models\Media::find($value) : null;
    $preview = $media ? upload_url($media->path) : null;
    $uploadName = str_ends_with($name, ']') ? substr($name, 0, -1).'__upload]' : $name.'__upload';
@endphp
<div x-data="{
        id: @js($media?->id),
        url: @js($preview),
        picker: false, q: '', results: [], loading: false,
        async search() {
            this.loading = true;
            const res = await fetch(@js(route('admin.media.picker')) + '?q=' + encodeURIComponent(this.q), { headers: { Accept: 'application/json' } });
            this.results = (await res.json()).data;
            this.loading = false;
        },
        choose(item) { this.id = item.id; this.url = item.url; this.picker = false; },
        preview(e) { const f = e.target.files[0]; if (f) { this.url = URL.createObjectURL(f); } },
     }" class="flex items-start gap-3">
    <div class="flex h-24 w-32 shrink-0 items-center justify-center overflow-hidden rounded-md border border-dashed border-zinc-300 bg-zinc-50">
        <template x-if="url"><img :src="url" alt="" class="h-full w-full object-cover"></template>
        <template x-if="!url"><span class="text-xs text-zinc-400">Χωρίς εικόνα</span></template>
    </div>
    <div class="space-y-2 text-sm">
        <input type="hidden" name="{{ $name }}" :value="id ?? ''" id="{{ $id }}">
        <input type="file" name="{{ $uploadName }}" accept="image/*" @change="preview" class="block text-xs file:mr-2 file:rounded file:border-0 file:bg-zinc-100 file:px-2 file:py-1">
        <div class="flex gap-2">
            <button type="button" class="a-btn a-btn-sm" @click="picker = true; search()">Βιβλιοθήκη</button>
            <button type="button" class="a-btn a-btn-sm" x-show="id || url" @click="id = null; url = null">Αφαίρεση</button>
        </div>
        <p class="text-xs text-zinc-400" x-show="id">Media #<span x-text="id"></span></p>
    </div>

    <div x-show="picker" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="picker = false">
        <div class="absolute inset-0 bg-black/40" @click="picker = false"></div>
        <div class="relative flex max-h-[80vh] w-full max-w-3xl flex-col rounded-xl bg-white shadow-xl">
            <div class="flex items-center gap-2 border-b p-3">
                <input type="search" x-model="q" @input.debounce.300ms="search()" placeholder="Αναζήτηση αρχείου…" class="a-input">
                <button type="button" class="a-btn" @click="picker = false">Κλείσιμο</button>
            </div>
            <div class="grid grid-cols-3 gap-2 overflow-y-auto p-3 sm:grid-cols-5">
                <template x-for="item in results" :key="item.id">
                    <button type="button" class="group overflow-hidden rounded border hover:ring-2 hover:ring-emerald-600" @click="choose(item)">
                        <img :src="item.thumb" alt="" class="aspect-square w-full object-cover" loading="lazy">
                        <span class="block truncate px-1 py-0.5 text-[11px]" x-text="item.title"></span>
                    </button>
                </template>
                <p x-show="!loading && !results.length" class="col-span-full py-6 text-center text-sm text-zinc-500">Κανένα αποτέλεσμα.</p>
            </div>
        </div>
    </div>
</div>
