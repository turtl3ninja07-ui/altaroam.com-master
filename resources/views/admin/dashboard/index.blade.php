@extends('admin.layouts.app')

@section('title', 'Πίνακας ελέγχου')
@section('heading', 'Πίνακας ελέγχου')
@section('breadcrumb', 'Πίνακας ελέγχου')

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ($counts as $count)
            @php([$label, $value, $href, $tone] = $count + [3 => 'zinc'])
            <x-admin.stat :label="$label" :value="$value" :href="$href" :tone="$tone" />
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-admin.card title="Διαδρομές προς έλεγχο" class="lg:col-span-2">
            @forelse ($pendingRoutes as $route)
                <div class="flex items-center gap-3 border-b border-zinc-100 py-2 last:border-0">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('admin.routes.edit', $route->id) }}" class="font-medium hover:text-emerald-700">{{ $route->title }}</a>
                        <p class="text-xs text-zinc-500">{{ $route->author?->display_name ?? '—' }} · {{ $route->updated_at?->diffForHumans() }}</p>
                    </div>
                    <x-admin.post-button :action="route('admin.routes.action', [$route->id, 'approve'])" label="Έγκριση" style="a-btn-primary" small />
                    <a href="{{ route('admin.routes.edit', $route->id) }}" class="a-btn a-btn-sm">Έλεγχος</a>
                </div>
            @empty
                <p class="text-sm text-zinc-500">Καμία διαδρομή σε αναμονή. 🎉</p>
            @endforelse
        </x-admin.card>

        <x-admin.card title="Moderation κοινότητας">
            <ul class="space-y-2 text-sm">
                @foreach ($moderation as [$label, $value, $href])
                    <li class="flex justify-between"><a href="{{ $href }}" class="hover:text-emerald-700">{{ $label }}</a>
                        <span @class(['a-badge', 'bg-amber-100 text-amber-800' => $value, 'bg-zinc-100 text-zinc-500' => ! $value])>{{ $value }}</span></li>
                @endforeach
            </ul>
        </x-admin.card>

        <x-admin.card title="Τελευταία μηνύματα" class="lg:col-span-2">
            @forelse ($messages as $message)
                <a href="{{ route('admin.contact-messages.edit', $message->id) }}" class="block border-b border-zinc-100 py-2 last:border-0 hover:bg-zinc-50">
                    <p class="text-sm font-medium">{{ $message->subject ?: 'Μήνυμα' }} <span class="font-normal text-zinc-500">· {{ $message->name }}</span></p>
                    <p class="truncate text-xs text-zinc-500">{{ \Illuminate\Support\Str::limit($message->message, 120) }} · {{ $message->created_at?->format('d/m/Y H:i') }}</p>
                </a>
            @empty
                <p class="text-sm text-zinc-500">Δεν υπάρχουν μηνύματα.</p>
            @endforelse
        </x-admin.card>

        <x-admin.card title="Νέες εγγραφές">
            <ul class="space-y-2 text-sm">
                @foreach ($signups as $user)
                    <li class="flex justify-between gap-2">
                        <a href="{{ route('admin.users.edit', $user->id) }}" class="truncate hover:text-emerald-700">{{ $user->display_name }}</a>
                        <span class="shrink-0 text-xs text-zinc-500">{{ $user->created_at?->format('d/m/Y') }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($subscribers->isNotEmpty())
                <p class="mt-4 mb-1 text-xs font-semibold text-zinc-500 uppercase">Newsletter</p>
                <ul class="space-y-1 text-xs text-zinc-600">
                    @foreach ($subscribers as $s)<li class="truncate">{{ $s->email }}</li>@endforeach
                </ul>
            @endif
        </x-admin.card>
    </div>
</div>
@endsection
