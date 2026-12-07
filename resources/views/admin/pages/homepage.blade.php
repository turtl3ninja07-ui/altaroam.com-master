@extends('admin.layouts.app')

@section('title', 'Κείμενα αρχικής')
@section('heading', 'Κείμενα αρχικής σελίδας')
@section('breadcrumb')
    <a href="{{ route('admin.pages.index') }}" class="hover:text-zinc-900">Σελίδες</a> / Αρχική
@endsection
@section('actions')
    <a href="{{ route('home') }}" target="_blank" class="a-btn">Προβολή ↗</a>
    <a href="{{ route('admin.pages.edit', $pages['el']->id) }}" class="a-btn">Σελίδα #{{ $pages['el']->id }}</a>
@endsection

@section('content')
<form method="POST" action="{{ route('admin.homepage.update') }}" enctype="multipart/form-data" class="space-y-6" x-data="{ tab: 'el' }">
    @csrf
    @method('PUT')
    <x-admin.translation-tabs />
    <p class="text-sm text-zinc-500">Κενά πεδία εμφανίζουν το προεπιλεγμένο κείμενο της γλώσσας (lang/*/home.php).</p>

    @foreach (['el', 'en'] as $locale)
        @php($stored = is_array($pages[$locale]?->blocks) ? $pages[$locale]->blocks : [])
        <div x-show="tab === @js($locale)" @if ($locale === 'en') x-cloak @endif class="grid gap-6 md:grid-cols-2">
            @foreach ($blocks as $group => $fields)
                <x-admin.card :title="$group">
                    <div class="space-y-4">
                        @foreach ($fields as $key => [$label, $type])
                            @php($name = "blocks[{$locale}][{$key}]")
                            @php($value = old("blocks.{$locale}.{$key}", $stored[$key] ?? ''))
                            <div>
                                <label class="a-label" for="b_{{ $locale }}_{{ $key }}">{{ $label }} <span class="font-mono text-[11px] text-zinc-400">{{ $key }}</span></label>
                                @if ($type === 'media')
                                    <x-admin.media-input :name="$name" :value="(int) $value ?: null" :id="'b_'.$locale.'_'.$key" />
                                @elseif ($type === 'textarea')
                                    <textarea id="b_{{ $locale }}_{{ $key }}" name="{{ $name }}" rows="3" class="a-input">{{ str_replace('\r\n', "\n", $value) }}</textarea>
                                @else
                                    <input id="b_{{ $locale }}_{{ $key }}" name="{{ $name }}" value="{{ $value }}" class="a-input">
                                @endif
                                @error("blocks.{$locale}.{$key}")<p class="a-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </x-admin.card>
            @endforeach
        </div>
    @endforeach

    <div class="sticky bottom-0 -mx-4 border-t border-zinc-200 bg-white/90 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6">
        <button class="a-btn a-btn-primary">Αποθήκευση</button>
    </div>
</form>
@endsection
