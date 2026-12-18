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

        @if ($trips->isEmpty() && $plans->isEmpty())
            <p class="ar-disc-empty">{{ __('trips.no_trips') }}</p>
        @endif

        {{-- Plans of the planner, kept in the account (planner_user_plans) --}}
        @if ($plans->isNotEmpty())
            <section class="ar-disc-section">
                @if ($trips->isNotEmpty())
                    <h2>{{ __('trips.plans') }}</h2>
                @endif
                <div class="ar-disc-list">
                    @foreach ($plans as $plan)
                        <div class="ar-disc-row">
                            <span class="ar-disc-row-icon" aria-hidden="true">⇢</span>
                            <a class="ar-disc-row-body" href="{{ $plan->openUrl() }}">
                                <strong>{{ $plan->name }}</strong>
                                <small>{{ trans_choice('trips.plan_days', $plan->days, ['count' => $plan->days]) }}@if ($plan->distance_km) · {{ __('trips.plan_km', ['km' => number_format($plan->distance_km, 1, ',', '.')]) }}@endif · {{ \Illuminate\Support\Carbon::createFromTimestampMs($plan->client_updated)->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</small>
                            </a>
                            <a class="ar-disc-chip" href="{{ $plan->openUrl() }}">{{ __('trips.open') }}</a>
                            <form method="post" action="{{ route('trips.plan_v2.my.destroy', $plan->client_id) }}" onsubmit="return confirm(@js(__('trips.confirm_delete_plan')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ar-disc-chip is-danger">{{ __('trips.delete') }}</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Trips saved with the previous (v1) planner: still viewable, shareable and editable in it --}}
        @if ($trips->isNotEmpty())
            <section class="ar-disc-section">
                @if ($plans->isNotEmpty())
                    <h2>{{ __('trips.old_trips') }}</h2>
                @endif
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
            </section>
        @endif
    </div>
</x-layouts.site>
