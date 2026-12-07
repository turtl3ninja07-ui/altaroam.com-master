{{-- One-click POST action, optionally confirmed --}}
@props(['action', 'label', 'confirm' => null, 'style' => '', 'small' => false, 'method' => 'POST', 'fields' => []])
<form method="POST" action="{{ $action }}" class="inline" x-data
      @if ($confirm) @submit.prevent="$store.confirm.ask($el, @js($confirm))" @endif>
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    @foreach ($fields as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <button type="submit" @class(['a-btn', $style, 'a-btn-sm' => $small])>{{ $label }}</button>
</form>
