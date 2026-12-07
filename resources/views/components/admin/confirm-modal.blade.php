{{-- Shared confirm dialog, opened by $store.confirm.ask(form, message) --}}
<div x-data x-show="$store.confirm.open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4"
     @keydown.escape.window="$store.confirm.cancel()">
    <div class="absolute inset-0 bg-black/40" @click="$store.confirm.cancel()"></div>
    <div class="relative w-full max-w-sm rounded-xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true" x-trap.noscroll="$store.confirm.open">
        <h2 class="text-base font-semibold">Επιβεβαίωση</h2>
        <p class="mt-2 text-sm text-zinc-600" x-text="$store.confirm.message"></p>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" class="a-btn" @click="$store.confirm.cancel()">Άκυρο</button>
            <button type="button" class="a-btn a-btn-danger" @click="$store.confirm.accept()">Συνέχεια</button>
        </div>
    </div>
</div>
