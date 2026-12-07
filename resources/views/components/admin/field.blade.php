{{--
    Renders one App\Admin\Field.
    $locale = 'en' renders the English translation input (name tr[en][field]).
--}}
@props(['field', 'value' => null, 'locale' => null, 'model' => null])
@php
    $isTr = $locale && $locale !== 'el';
    $name = $isTr ? "tr[{$locale}][{$field->name}]" : $field->name;
    $key = $isTr ? "tr.{$locale}.{$field->name}" : $field->name;
    $id = 'f_'.str_replace(['[', ']', '.'], '_', $key);
    $current = old($key, $value);
    $width = ['full' => 'sm:col-span-6', 'half' => 'sm:col-span-3', 'third' => 'sm:col-span-2'][$field->width] ?? 'sm:col-span-6';
    $errorKey = $key;
    // Field errors: announced and tied to the control (WCAG 3.3.1 / 4.1.2)
    $invalid = $errors->has($errorKey) ? 'aria-invalid="true" aria-describedby="'.$id.'_error"' : '';
@endphp
<div class="{{ $width }} col-span-6">
    @if ($field->type === 'checkbox')
        <input type="hidden" name="{{ $name }}" value="0">
        <label class="inline-flex items-center gap-2 text-sm font-medium text-zinc-700">
            <input type="checkbox" id="{{ $id }}" {!! $invalid !!} name="{{ $name }}" value="1" @checked((bool) $current) @disabled($field->disabled)
                   class="h-4 w-4 rounded border-zinc-300 text-emerald-700 focus:ring-emerald-600">
            {{ $field->label }}
        </label>
    @elseif ($field->type === 'view')
        @include($field->view, array_merge($field->viewData, ['field' => $field, 'model' => $model]))
    @else
        <label for="{{ $id }}" class="a-label">
            {{ $field->label }}
            @if ($field->required && ! $isTr)<span class="text-red-600">*</span>@endif
            @if ($isTr)<span class="a-badge ml-1 bg-sky-100 text-sky-800">EN</span>@endif
        </label>

        @switch($field->type)
            @case('html')
                @if ($field->isRichText())
                    <x-rich-text variant="admin">
                        <textarea id="{{ $id }}" {!! $invalid !!} name="{{ $name }}" rows="{{ max($field->rows, 8) }}" placeholder="{{ $field->placeholder }}"
                                  @if ($isTr) lang="{{ $locale }}" @endif class="a-input font-mono text-xs">{{ $current }}</textarea>
                    </x-rich-text>
                    @break
                @endif
            @case('textarea')
            @case('lines')
            @case('json')
                <textarea id="{{ $id }}" {!! $invalid !!} name="{{ $name }}" rows="{{ $field->type === 'html' ? max($field->rows, 8) : $field->rows }}"
                          placeholder="{{ $field->placeholder }}" @disabled($field->disabled)
                          @class(['a-input', 'font-mono text-xs' => in_array($field->type, ['html', 'json'])])>{{ $current }}</textarea>
                @break
            @case('select')
                <select id="{{ $id }}" {!! $invalid !!} name="{{ $name }}" class="a-input" @disabled($field->disabled)>
                    @unless ($field->required)<option value="">—</option>@endunless
                    @foreach ($field->options as $optValue => $optLabel)
                        <option value="{{ $optValue }}" @selected((string) $current === (string) $optValue)>{{ $optLabel }}</option>
                    @endforeach
                </select>
                @break
            @case('radio')
                <div class="flex flex-wrap gap-3">
                    @foreach ($field->options as $optValue => $optLabel)
                        <label class="inline-flex items-center gap-1.5 text-sm">
                            <input type="radio" name="{{ $name }}" value="{{ $optValue }}" @checked((string) $current === (string) $optValue) @disabled($field->disabled)
                                   class="border-zinc-300 text-emerald-700 focus:ring-emerald-600"> {{ $optLabel }}
                        </label>
                    @endforeach
                </div>
                @break
            @case('checkboxes')
                @php($selected = array_map('strval', (array) $current))
                <div x-data="{ q: '' }">
                    @if (count($field->options) > 12)
                        <input type="search" x-model="q" placeholder="Φίλτρο…" class="a-input mb-2">
                    @endif
                    <input type="hidden" name="{{ $name }}" value="">
                    <div class="grid max-h-60 grid-cols-1 gap-1 overflow-y-auto rounded-md border border-zinc-200 p-2 sm:grid-cols-2">
                        @foreach ($field->options as $optValue => $optLabel)
                            <label class="flex items-center gap-2 rounded px-1 py-0.5 text-sm hover:bg-zinc-50"
                                   x-show="!q || @js(mb_strtolower($optLabel)).includes(q.toLowerCase())">
                                <input type="checkbox" name="{{ $name }}[]" value="{{ $optValue }}" @checked(in_array((string) $optValue, $selected, true))
                                       class="h-4 w-4 rounded border-zinc-300 text-emerald-700 focus:ring-emerald-600">
                                {{ $optLabel }}
                            </label>
                        @endforeach
                    </div>
                </div>
                @break
            @case('media')
                <x-admin.media-input :name="$name" :value="$current" :id="$id" />
                @break
            @case('readonly')
                <div class="rounded-md bg-zinc-50 px-3 py-2 text-sm text-zinc-700">{{ $current ?? '—' }}</div>
                @break
            @default
                <input id="{{ $id }}" {!! $invalid !!} name="{{ $name }}" value="{{ $current }}" placeholder="{{ $field->placeholder }}" @disabled($field->disabled)
                       type="{{ ['number' => 'number', 'decimal' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'url' => 'url', 'email' => 'email'][$field->type] ?? 'text' }}"
                       @if ($field->type === 'decimal') step="any" @endif
                       class="a-input">
        @endswitch

        @if ($field->help)<p class="a-help">{{ $field->help }}</p>@endif
    @endif
    @error($errorKey)<p class="a-error" id="{{ $id }}_error" role="alert">{{ $message }}</p>@enderror
</div>
