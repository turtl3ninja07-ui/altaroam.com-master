{{-- Ordered list of image URLs ({name}[]) + multi-upload ({name}__uploads[]) --}}
@props(['name' => 'gallery', 'urls' => []])
@php($urls = old($name, $urls))
<div x-data="{ items: @js(array_values(array_filter((array) $urls))), add: '' }" class="space-y-3">
    <input type="hidden" name="{{ $name }}_present" value="1">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        <template x-for="(url, i) in items" :key="url + i">
            <div class="group relative overflow-hidden rounded-md border border-zinc-200 bg-zinc-50">
                <img :src="url" alt="" class="aspect-[4/3] w-full object-cover" loading="lazy">
                <input type="hidden" name="{{ $name }}[]" :value="url">
                <div class="absolute inset-x-0 bottom-0 flex justify-between gap-1 bg-black/50 p-1 opacity-0 transition group-hover:opacity-100">
                    <span class="flex gap-1">
                        <button type="button" class="a-btn a-btn-sm" @click="if (i > 0) items.splice(i - 1, 0, items.splice(i, 1)[0])" title="Αριστερά">←</button>
                        <button type="button" class="a-btn a-btn-sm" @click="if (i < items.length - 1) items.splice(i + 1, 0, items.splice(i, 1)[0])" title="Δεξιά">→</button>
                    </span>
                    <button type="button" class="a-btn a-btn-sm text-red-700" @click="items.splice(i, 1)">✕</button>
                </div>
            </div>
        </template>
    </div>
    <p x-show="!items.length" class="text-sm text-zinc-500">Δεν υπάρχουν εικόνες.</p>
    <div class="flex flex-wrap items-center gap-2">
        <input type="url" x-model="add" placeholder="https://… (URL εικόνας, π.χ. Cloudinary)" class="a-input max-w-md" @keydown.enter.prevent="if (add) { items.push(add); add = '' }">
        <button type="button" class="a-btn" @click="if (add) { items.push(add); add = '' }">Προσθήκη URL</button>
        <label class="a-btn cursor-pointer">Ανέβασμα αρχείων
            <input type="file" name="{{ $name }}__uploads[]" accept="image/*" multiple class="sr-only">
        </label>
    </div>
    <p class="a-help">Τα νέα αρχεία προστίθενται στο τέλος μετά την αποθήκευση.</p>
</div>
