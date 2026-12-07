{{-- Table shell: <x-admin.table :items="$paginator"> <x-slot:head>…</x-slot> rows… </x-admin.table> --}}
@props(['items' => null, 'empty' => 'Δεν βρέθηκαν εγγραφές.'])
<div class="a-card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-zinc-200 text-sm">
            <thead class="bg-zinc-50"><tr>{{ $head }}</tr></thead>
            <tbody class="divide-y divide-zinc-100">
                {{ $slot }}
            </tbody>
        </table>
    </div>
    @if ($items !== null && $items->isEmpty())
        <p class="px-4 py-10 text-center text-sm text-zinc-500">{{ $empty }}</p>
    @endif
    @if ($items instanceof \Illuminate\Contracts\Pagination\Paginator && $items->hasPages())
        <div class="border-t border-zinc-100 px-4 py-3">{{ $items->links() }}</div>
    @endif
</div>
@if ($items instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <p class="mt-2 text-xs text-zinc-500">Σύνολο: {{ $items->total() }}</p>
@endif
