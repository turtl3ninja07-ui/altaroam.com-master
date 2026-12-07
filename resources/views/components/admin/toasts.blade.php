{{-- Flash toasts: session('success'|'error'|'warning') + $store.toasts.push() from JS --}}
@php
    $flashes = collect(['success', 'error', 'warning'])
        ->filter(fn ($type) => session()->has($type))
        ->map(fn ($type) => ['type' => $type, 'message' => session($type)])
        ->values();
@endphp
<div x-data x-init="@js($flashes).forEach(f => $store.toasts.push(f.message, f.type))"
     class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-80 flex-col gap-2" aria-live="polite">
    <template x-for="toast in $store.toasts.items" :key="toast.id">
        <div x-transition.opacity
             class="pointer-events-auto flex items-start gap-2 rounded-lg border px-4 py-3 text-sm shadow-lg"
             :class="{
                'border-emerald-200 bg-emerald-50 text-emerald-900': toast.type === 'success',
                'border-red-200 bg-red-50 text-red-900': toast.type === 'error',
                'border-amber-200 bg-amber-50 text-amber-900': toast.type === 'warning',
             }"
             role="status">
            <span class="flex-1" x-text="toast.message"></span>
            <button type="button" class="opacity-60 hover:opacity-100" @click="$store.toasts.dismiss(toast.id)" aria-label="Κλείσιμο">✕</button>
        </div>
    </template>
</div>
@if ($flashes->isNotEmpty())
    {{-- Fallback for non-JS / tests --}}
    <noscript>@foreach ($flashes as $flash)<p>{{ $flash['message'] }}</p>@endforeach</noscript>
@endif
