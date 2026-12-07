{{-- Ελληνικά / English tabs; expects x-data="{ tab: 'el' }" on an ancestor --}}
<div class="flex gap-1 rounded-lg bg-zinc-100 p-1 text-sm font-medium" role="tablist">
    <button type="button" role="tab" class="flex-1 rounded-md px-3 py-1.5" :class="tab === 'el' ? 'bg-white shadow-xs' : 'text-zinc-500'" @click="tab = 'el'">🇬🇷 Ελληνικά</button>
    <button type="button" role="tab" class="flex-1 rounded-md px-3 py-1.5" :class="tab === 'en' ? 'bg-white shadow-xs' : 'text-zinc-500'" @click="tab = 'en'">🇬🇧 English</button>
</div>
