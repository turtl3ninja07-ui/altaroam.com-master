@php($rows = old('timeline_rows', $model?->timeline->map(fn ($t) => ['date' => $t->date?->format('Y-m-d'), 'title' => $t->title, 'description' => $t->description, 'organization_id' => $t->organization_id])->all() ?? []))
<input type="hidden" name="timeline_present" value="1">
<div x-data="repeater(@js($rows), { date: '', title: '', description: '', organization_id: '' })" class="space-y-2">
    <label class="a-label">04 Trail timeline</label>
    <template x-for="(row, i) in rows" :key="i">
        <div class="grid gap-2 rounded border border-zinc-200 p-2 sm:grid-cols-[9rem_1fr_12rem_auto]">
            <input type="date" class="a-input" :name="`timeline_rows[${i}][date]`" x-model="row.date">
            <input class="a-input" placeholder="Τίτλος" :name="`timeline_rows[${i}][title]`" x-model="row.title">
            <select class="a-input" :name="`timeline_rows[${i}][organization_id]`" x-model="row.organization_id">
                <option value="">— Φορέας —</option>
                @foreach ($orgs as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach
            </select>
            <button type="button" class="a-btn a-btn-sm text-red-700" @click="remove(i)">✕</button>
            <textarea class="a-input sm:col-span-4" rows="2" placeholder="Περιγραφή" :name="`timeline_rows[${i}][description]`" x-model="row.description"></textarea>
        </div>
    </template>
    <button type="button" class="a-btn a-btn-sm" @click="add()">+ Γεγονός</button>
</div>
