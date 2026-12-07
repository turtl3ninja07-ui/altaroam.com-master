<x-layouts.site
    :title="__('trips.my_trips')"
    :noindex="true"
    body-class="page ar-disc-page ar-trips-index">
    <div class="ar-disc">
        <header class="ar-disc-hero">
            <span class="ar-disc-kicker">{{ __('trips.kicker') }}</span>
            <h1>{{ __('trips.my_trips') }}</h1>
            <div class="ar-disc-actions">
                <a class="ar-disc-btn" href="{{ lroute('trips.plan') }}">＋ {{ __('trips.new_trip') }}</a>
            </div>
        </header>

        @if ($trips->isEmpty())
            <p class="ar-disc-empty">{{ __('trips.no_trips') }}</p>
        @else
            <div class="ar-disc-list">
                @foreach ($trips as $trip)
                    <div class="ar-disc-row">
                        <span class="ar-disc-row-icon" aria-hidden="true">⇢</span>
                        <a class="ar-disc-row-body" href="{{ lroute('trips.show', $trip) }}">
                            <strong>{{ $trip->title }}</strong>
                            <small>{{ trans_choice('trips.items_count', $trip->items_count, ['count' => $trip->items_count]) }} · {{ $trip->updated_at->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</small>
                        </a>
                        <a class="ar-disc-chip" href="{{ lroute('trips.plan', ['trip' => $trip->share_token]) }}">{{ __('trips.edit') }}</a>
                        <form method="post" action="{{ route('trips.destroy', $trip) }}" onsubmit="return confirm(@js(__('trips.confirm_delete')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="ar-disc-chip is-danger">{{ __('trips.delete') }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.site>
