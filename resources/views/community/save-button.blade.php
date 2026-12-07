{{-- Heart / save button (route cards + route page). Toggles the shared favorites (also the PWA's). variant: card | page --}}
@php
    $variant ??= 'card';
    $saved = \App\Support\Community\Saved::isSaved($route->id);
    $saveLabels = [
        'add' => __('community.saved.add'),
        'remove' => __('community.saved.remove'),
        'save' => __('community.saved.save'),
        'saved' => __('community.saved.saved'),
    ];
@endphp
@auth
    <form method="post" action="{{ route('routes.save', $route) }}" class="ar-save-form ar-save-{{ $variant }}"
          x-data="arSave({ saved: @js($saved), labels: @js($saveLabels) })" @submit.prevent="toggle()">
        @csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
        <input type="hidden" name="saved" value="{{ $saved ? 0 : 1 }}" :value="saved ? 0 : 1">
        <button type="submit" @class(['ar-save-btn', 'is-saved' => $saved]) :class="{ 'is-saved': saved }"
                aria-pressed="{{ $saved ? 'true' : 'false' }}" :aria-pressed="saved ? 'true' : 'false'"
                aria-label="{{ $saved ? $saveLabels['remove'] : $saveLabels['add'] }}" :aria-label="saved ? labels.remove : labels.add"
                title="{{ $saved ? $saveLabels['remove'] : $saveLabels['add'] }}" :title="saved ? labels.remove : labels.add" :disabled="busy">
            <span class="ar-save-icon" aria-hidden="true" x-text="saved ? '♥' : '♡'">{{ $saved ? '♥' : '♡' }}</span>
            @if ($variant === 'page')
                <span class="ar-save-text" x-text="saved ? labels.saved : labels.save">{{ $saved ? $saveLabels['saved'] : $saveLabels['save'] }}</span>
            @endif
        </button>
    </form>
@else
    <div class="ar-save-form ar-save-{{ $variant }}" x-data>
        <button type="button" class="ar-save-btn" @click.prevent="$store.auth.open('login')"
                aria-label="{{ __('community.saved.login') }}" title="{{ __('community.saved.login') }}">
            <span class="ar-save-icon" aria-hidden="true">♡</span>
            @if ($variant === 'page')
                <span class="ar-save-text">{{ $saveLabels['save'] }}</span>
            @endif
        </button>
    </div>
@endauth
