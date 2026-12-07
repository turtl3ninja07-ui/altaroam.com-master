{{--
    Rich-text editor around a <textarea> (the slot). The textarea stays the form field, so the
    form works without JS; with JS, Alpine.data('richText') lazy-loads Tiptap and hides it.
    variant: admin (Tailwind /admin look) | dashboard (dark Contributor Hub / EcoSystem look).
    Toolbar labels: lang/{el,en}/richtext.php. HTML is sanitized on save by Html::sanitize().
--}}
@props(['variant' => 'admin', 'counter' => true])
@php
    $mod = 'Ctrl/⌘+';
    $tip = fn (string $key, ?string $keys = null) => __("richtext.{$key}").($keys ? " ({$mod}{$keys})" : '');
    $svg = fn (string $d) => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$d.'</svg>';
    $groups = [
        [
            ['paragraph', 'Alt+0', '<span class="rt-glyph">¶</span>'],
            ['h2', 'Alt+2', '<span class="rt-glyph">H2</span>'],
            ['h3', 'Alt+3', '<span class="rt-glyph">H3</span>'],
        ],
        [
            ['bold', 'B', '<span class="rt-glyph rt-glyph-b">B</span>'],
            ['italic', 'I', '<span class="rt-glyph rt-glyph-i">I</span>'],
        ],
        [
            ['bulletList', 'Shift+8', $svg('<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>'), 'bullet_list'],
            ['orderedList', 'Shift+7', $svg('<path d="M10 6h10M10 12h10M10 18h10M4 4h1v4M4 8h2M4 14.5a1.5 1.5 0 013 0c0 1-3 2-3 3.5h3"/>'), 'ordered_list'],
            ['blockquote', 'Shift+B', $svg('<path d="M7 7H4v5h3l-1 5M17 7h-3v5h3l-1 5"/>')],
            ['link', 'K', $svg('<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>')],
        ],
        [
            ['clear', null, $svg('<path d="M6 5h12M12 5l-3 14M4 20l16-16"/>')],
        ],
        [
            ['undo', 'Z', $svg('<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/>')],
            ['redo', 'Shift+Z', $svg('<path d="M15 14l5-5-5-5"/><path d="M20 9H9a5 5 0 000 10h3"/>')],
        ],
    ];
@endphp
<div {{ $attributes->class(['rt', 'rt--'.$variant]) }} x-data="richText" :class="{ 'is-ready': ready, 'is-focused': focused }"
     @focusin="focused = true" @focusout="focused = $el.contains($event.relatedTarget)">
    <div class="rt-toolbar" role="toolbar" aria-label="{{ __('richtext.toolbar') }}" x-show="ready" x-cloak>
        @foreach ($groups as $group)
            <div class="rt-group">
                @foreach ($group as $button)
                    @php([$command, $keys, $icon] = $button)
                    @php($label = $tip($button[3] ?? $command, $keys))
                    <button type="button" class="rt-btn" title="{{ $label }}" aria-label="{{ $label }}" @mousedown.prevent
                            @click="run('{{ $command }}')"
                            @if (in_array($command, ['undo', 'redo'], true))
                                :disabled="!{{ $command === 'undo' ? 'canUndo' : 'canRedo' }}"
                            @elseif ($command !== 'clear')
                                :class="{ 'is-active': active.{{ $command }} }" :aria-pressed="active.{{ $command }} ? 'true' : 'false'"
                            @endif
                    >{!! $icon !!}</button>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="rt-link" x-show="link.open" x-cloak x-transition.opacity.duration.100ms role="dialog" aria-label="{{ __('richtext.link') }}"
         @keydown.escape.prevent.stop="closeLink()" @click.outside="closeLink(false)">
        <span class="rt-link-title">{{ __('richtext.link_url') }}</span>
        <div class="rt-link-row">
            <input type="url" data-rt-link-input x-model="link.url" @input="link.error = false" @keydown.enter.prevent="applyLink()"
                   placeholder="{{ __('richtext.link_placeholder') }}" aria-label="{{ __('richtext.link_url') }}" autocomplete="off" spellcheck="false">
            <button type="button" class="rt-link-apply" @click="applyLink()">{{ __('richtext.link_apply') }}</button>
        </div>
        <p class="rt-link-error" x-show="link.error" x-cloak role="alert">{{ __('richtext.link_invalid') }}</p>
        <div class="rt-link-row rt-link-foot">
            <label class="rt-check"><input type="checkbox" x-model="link.blank"> <span>{{ __('richtext.link_new_tab') }}</span></label>
            <span class="rt-link-actions">
                <button type="button" class="rt-link-ghost" x-show="link.editing" @click="removeLink()">{{ __('richtext.link_remove') }}</button>
                <button type="button" class="rt-link-ghost" @click="closeLink()">{{ __('richtext.link_cancel') }}</button>
            </span>
        </div>
    </div>

    {{ $slot }}

    <div class="rt-surface" data-rt-surface x-show="ready" x-cloak></div>

    @if ($counter)
        <div class="rt-footer" x-show="ready" x-cloak><span x-text="chars.toLocaleString()"></span> {{ __('richtext.chars') }}</div>
    @endif
    <p class="rt-failed" x-show="failed" x-cloak>{{ __('richtext.failed') }}</p>
</div>
