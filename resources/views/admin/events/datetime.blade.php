{{-- Event start / end as datetime-local inputs in Athens time (EventResource::fill converts to UTC) --}}
@php
    $fmt = fn ($d) => $d ? \App\Support\Events\EventPresenter::local($d)->format('Y-m-d\TH:i') : null;
@endphp
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div>
        <label for="f_starts_at" class="a-label">Έναρξη <span class="text-red-600">*</span></label>
        <input id="f_starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', $fmt($model?->starts_at)) }}" class="a-input" required>
        @error('starts_at')<p class="a-error" role="alert">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="f_ends_at" class="a-label">Λήξη</label>
        <input id="f_ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at', $fmt($model?->ends_at)) }}" class="a-input">
        @error('ends_at')<p class="a-error" role="alert">{{ $message }}</p>@enderror
    </div>
</div>
