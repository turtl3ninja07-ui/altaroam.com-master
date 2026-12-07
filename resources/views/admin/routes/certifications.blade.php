@php($rows = old('cert_rows', $model?->certifications->map(fn ($c) => ['title' => $c->title, 'issuer' => $c->issuer, 'date' => $c->date?->format('Y-m-d'), 'url' => $c->url])->all() ?? []))
<input type="hidden" name="certs_present" value="1">
<div x-data="repeater(@js($rows), { title: '', issuer: '', date: '', url: '' })" class="space-y-2">
    <label class="a-label">Πιστοποιήσεις</label>
    <template x-for="(row, i) in rows" :key="i">
        <div class="grid gap-2 rounded border border-zinc-200 p-2 sm:grid-cols-[1fr_1fr_9rem_1fr_auto]">
            <input class="a-input" placeholder="Τίτλος" :name="`cert_rows[${i}][title]`" x-model="row.title">
            <input class="a-input" placeholder="Φορέας" :name="`cert_rows[${i}][issuer]`" x-model="row.issuer">
            <input type="date" class="a-input" :name="`cert_rows[${i}][date]`" x-model="row.date">
            <input class="a-input" placeholder="https://…" :name="`cert_rows[${i}][url]`" x-model="row.url">
            <button type="button" class="a-btn a-btn-sm text-red-700" @click="remove(i)">✕</button>
        </div>
    </template>
    <button type="button" class="a-btn a-btn-sm" @click="add()">+ Πιστοποίηση</button>
</div>
