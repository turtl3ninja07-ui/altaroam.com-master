{{-- Ordered list of partner organizations (route_partners.position) --}}
@php($selected = old('partner_ids', $model?->partners->pluck('id')->all() ?? []))
<input type="hidden" name="partners_present" value="1">
<div x-data="{ ids: @js(array_map('intval', $selected)), orgs: @js($orgs), pick: '' }" class="space-y-2">
    <label class="a-label">Trail partners</label>
    <ul class="space-y-1">
        <template x-for="(id, i) in ids" :key="id">
            <li class="flex items-center gap-2 rounded border border-zinc-200 px-2 py-1 text-sm">
                <input type="hidden" name="partner_ids[]" :value="id">
                <span class="flex-1" x-text="orgs[id] ?? ('#' + id)"></span>
                <button type="button" class="a-btn a-btn-sm" @click="if (i > 0) ids.splice(i - 1, 0, ids.splice(i, 1)[0])">↑</button>
                <button type="button" class="a-btn a-btn-sm text-red-700" @click="ids.splice(i, 1)">✕</button>
            </li>
        </template>
    </ul>
    <div class="flex gap-2">
        <select x-model="pick" class="a-input">
            <option value="">— Προσθήκη φορέα —</option>
            <template x-for="(title, id) in orgs" :key="id">
                <option :value="id" x-text="title" :disabled="ids.includes(Number(id))"></option>
            </template>
        </select>
        <button type="button" class="a-btn" @click="if (pick) { ids.push(Number(pick)); pick = '' }">Προσθήκη</button>
    </div>
</div>
