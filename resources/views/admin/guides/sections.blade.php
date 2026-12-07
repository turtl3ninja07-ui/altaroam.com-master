{{-- Guide section builder: title, content, image, box (tip/warning/advice) + English per section --}}
@php
    $rows = old('sections', $model?->sections->map(fn ($s) => [
        'id' => $s->id, 'title' => $s->title, 'content' => $s->content, 'box_type' => $s->box_type,
        'box_content' => $s->box_content, 'image_media_id' => $s->image_media_id,
        'en' => ['title' => $s->translationFor('en', 'title'), 'content' => $s->translationFor('en', 'content'), 'box_content' => $s->translationFor('en', 'box_content')],
    ])->values()->all() ?? []);
@endphp
<input type="hidden" name="sections_present" value="1">
<div x-data="repeater(@js($rows), { id: null, title: '', content: '', box_type: 'none', box_content: '', image_media_id: null, en: { title: '', content: '', box_content: '' } })" class="space-y-4">
    <template x-for="(row, i) in rows" :key="i">
        <div class="rounded-lg border border-zinc-200 p-4" x-data="{ lang: 'el' }">
            <div class="mb-3 flex items-center gap-2">
                <span class="a-badge bg-zinc-900 text-white" x-text="'Ενότητα ' + (i + 1)"></span>
                <input type="hidden" :name="`sections[${i}][id]`" :value="row.id ?? ''">
                <div class="ml-auto flex gap-1">
                    <button type="button" class="a-btn a-btn-sm" :class="lang === 'el' && 'bg-zinc-100'" @click="lang = 'el'">EL</button>
                    <button type="button" class="a-btn a-btn-sm" :class="lang === 'en' && 'bg-zinc-100'" @click="lang = 'en'">EN</button>
                    <button type="button" class="a-btn a-btn-sm" @click="move(i, -1)" title="Πάνω">↑</button>
                    <button type="button" class="a-btn a-btn-sm" @click="move(i, 1)" title="Κάτω">↓</button>
                    <button type="button" class="a-btn a-btn-sm text-red-700" @click="remove(i)">Αφαίρεση</button>
                </div>
            </div>
            <div x-show="lang === 'el'" class="grid gap-3">
                <div><label class="a-label">Τίτλος</label><input class="a-input" :name="`sections[${i}][title]`" x-model="row.title"></div>
                <div><label class="a-label" :for="`sec-${i}-content`">Περιεχόμενο</label><x-rich-text variant="admin" x-effect="external(row.content)"><textarea class="a-input font-mono text-xs" rows="8" :id="`sec-${i}-content`" :name="`sections[${i}][content]`" x-model="row.content"></textarea></x-rich-text></div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="a-label">Box</label>
                        <select class="a-input" :name="`sections[${i}][box_type]`" x-model="row.box_type">
                            @foreach ($boxTypes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2" x-show="row.box_type !== 'none'">
                        <label class="a-label" :for="`sec-${i}-box`">Περιεχόμενο box</label>
                        <x-rich-text variant="admin" :counter="false" x-effect="external(row.box_content)"><textarea class="a-input font-mono text-xs" rows="3" :id="`sec-${i}-box`" :name="`sections[${i}][box_content]`" x-model="row.box_content"></textarea></x-rich-text>
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="a-label">Εικόνα (media ID)</label>
                        <input type="number" class="a-input" :name="`sections[${i}][image_media_id]`" x-model="row.image_media_id">
                    </div>
                    <div>
                        <label class="a-label">ή νέο αρχείο</label>
                        <input type="file" accept="image/*" :name="`sections[${i}][image_media_id__upload]`" class="text-xs">
                    </div>
                </div>
            </div>
            <div x-show="lang === 'en'" x-cloak class="grid gap-3">
                <div><label class="a-label">Title (EN)</label><input class="a-input" :name="`sections[${i}][en][title]`" x-model="row.en.title" :placeholder="row.title"></div>
                <div><label class="a-label" :for="`sec-${i}-en-content`">Content (EN)</label><x-rich-text variant="admin" x-effect="external(row.en.content)"><textarea class="a-input font-mono text-xs" rows="8" lang="en" :id="`sec-${i}-en-content`" :name="`sections[${i}][en][content]`" x-model="row.en.content"></textarea></x-rich-text></div>
                <div x-show="row.box_type !== 'none'"><label class="a-label" :for="`sec-${i}-en-box`">Box content (EN)</label><x-rich-text variant="admin" :counter="false" x-effect="external(row.en.box_content)"><textarea class="a-input font-mono text-xs" rows="3" lang="en" :id="`sec-${i}-en-box`" :name="`sections[${i}][en][box_content]`" x-model="row.en.box_content"></textarea></x-rich-text></div>
            </div>
        </div>
    </template>
    <button type="button" class="a-btn" @click="add()">+ Ενότητα</button>
</div>
