@props(['title' => null, 'description' => null])
<section {{ $attributes->merge(['class' => 'a-card']) }}>
    @if ($title)
        <header class="border-b border-zinc-100 px-5 py-3">
            <h2 class="text-sm font-semibold text-zinc-900">{{ $title }}</h2>
            @if ($description)<p class="mt-0.5 text-xs text-zinc-500">{{ $description }}</p>@endif
        </header>
    @endif
    <div class="p-5">{{ $slot }}</div>
</section>
