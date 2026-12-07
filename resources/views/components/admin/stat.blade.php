@props(['label', 'value', 'href' => null, 'tone' => 'zinc'])
<a href="{{ $href ?? '#' }}" class="a-card block p-4 transition hover:border-emerald-300">
    <p class="text-xs font-medium text-zinc-500 uppercase">{{ $label }}</p>
    <p @class(['mt-1 text-2xl font-semibold', 'text-amber-600' => $tone === 'amber', 'text-zinc-900' => $tone !== 'amber'])>{{ $value }}</p>
</a>
