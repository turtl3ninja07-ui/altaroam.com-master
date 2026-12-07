@props(['column', 'label', 'sortable' => true])
@php
    $active = request('sort') === $column;
    $dir = $active && request('dir') === 'asc' ? 'desc' : 'asc';
@endphp
<th scope="col" {{ $attributes->merge(['class' => 'px-4 py-2.5 text-left text-xs font-semibold tracking-wide text-zinc-500 uppercase']) }}>
    @if ($sortable)
        <a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'dir' => $dir, 'page' => null]) }}" class="inline-flex items-center gap-1 hover:text-zinc-900">
            {{ $label }}
            <span @class(['text-zinc-300' => ! $active])>{{ $active ? (request('dir') === 'asc' ? '▲' : '▼') : '↕' }}</span>
        </a>
    @else
        {{ $label }}
    @endif
</th>
