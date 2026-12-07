{{-- Search + filter selects for list screens (GET form, keeps sort) --}}
@props(['filters' => [], 'search' => true, 'placeholder' => 'Αναζήτηση…'])
<form method="GET" class="mb-4 flex flex-wrap items-end gap-2" x-data>
    @if ($search)
        <div class="min-w-48 flex-1">
            <label class="sr-only" for="q">Αναζήτηση</label>
            <input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" class="a-input">
        </div>
    @endif
    @foreach ($filters as $name => $filter)
        <div>
            <label class="sr-only" for="filter-{{ $name }}">{{ $filter['label'] }}</label>
            <select id="filter-{{ $name }}" name="{{ $name }}" class="a-input pr-8" @change="$el.form.submit()">
                <option value="">{{ $filter['label'] }}: όλα</option>
                @foreach ($filter['options'] as $value => $label)
                    <option value="{{ $value }}" @selected((string) request($name) === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endforeach
    @foreach (['sort', 'dir'] as $keep)
        @if (request()->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
    @endforeach
    <button class="a-btn">Φίλτρο</button>
    @if (collect(array_keys($filters))->push('q')->contains(fn ($k) => request()->filled($k)))
        <a href="{{ url()->current() }}" class="a-btn">Καθαρισμός</a>
    @endif
    {{ $slot }}
</form>
