{{-- Route moderation side panel: reject with reason, demo link --}}
@if ($model->status === 'pending')
    <div class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
        Η διαδρομή περιμένει έλεγχο. Η έγκριση τη δημοσιεύει και ειδοποιεί τον συντάκτη.
    </div>
    <form method="POST" action="{{ route('admin.routes.action', [$model->id, 'reject']) }}" x-data="{ open: false }" class="space-y-2">
        @csrf
        <button type="button" class="a-btn w-full text-red-700" @click="open = !open">✕ Απόρριψη…</button>
        <div x-show="open" x-cloak class="space-y-2">
            <label for="reject-reason" class="a-label">Αιτιολογία (στέλνεται στον συντάκτη)</label>
            <textarea id="reject-reason" name="reason" rows="3" required class="a-input"></textarea>
            <button class="a-btn a-btn-danger w-full">Απόρριψη & επιστροφή</button>
        </div>
    </form>
@endif
@if ($model->demo_token)
    <div class="space-y-1 text-xs" x-data="copyText(@js(route('routes.show', $model->slug).'?demo='.$model->demo_token))">
        <p class="font-medium text-zinc-700">Demo link</p>
        <div class="flex gap-1">
            <input readonly class="a-input font-mono text-[11px]" value="{{ route('routes.show', $model->slug) }}?demo={{ $model->demo_token }}">
            <button type="button" class="a-btn a-btn-sm" @click="copy()" x-text="copied ? '✓' : 'Copy'"></button>
        </div>
        <label class="mt-1 flex items-center gap-1.5">
            <input type="hidden" name="demo_mode" value="0" form="resource-form">
            <input type="checkbox" name="demo_mode" value="1" form="resource-form" @checked($model->demo_mode) class="rounded border-zinc-300 text-emerald-700">
            Demo mode (μόνο με link)
        </label>
    </div>
@endif
