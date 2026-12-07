@use('App\Support\Events\EventPresenter')
<x-dashboard.hub :title="__('events.dashboard.registrations').' · '.$event->title" section="events" :user="$user">
    <div class="ar-section-head">
        <div>
            <a href="{{ route('dashboard.events.edit', $event->id) }}">← {{ $event->title }}</a>
            <h1>{{ __('events.dashboard.registrations') }}</h1>
            <p class="ar-dashboard-subtitle">{{ EventPresenter::when($event) }} · {{ __('events.dashboard.signed_up', ['count' => $event->confirmedSpots(), 'capacity' => $event->capacity ?: '∞']) }}</p>
        </div>
        @if ($registrations->isNotEmpty())
            <a class="ar-hero-cta" href="{{ route('dashboard.events.registrations', [$event->id, 'format' => 'csv']) }}">CSV ↓</a>
        @endif
    </div>

    @if ($registrations->isEmpty())
        <div class="ar-empty"><p>{{ __('events.dashboard.no_registrations') }}</p></div>
    @else
        <table class="ar-table">
            <thead>
                <tr>
                    <th>{{ __('events.signup.name') }}</th>
                    <th>{{ __('events.signup.email') }}</th>
                    <th>{{ __('events.signup.phone') }}</th>
                    <th>{{ __('events.signup.spots') }}</th>
                    <th>{{ __('events.manage.status') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($registrations as $r)
                    <tr>
                        <td>{{ $r->name }}</td>
                        <td><a href="mailto:{{ $r->email }}">{{ $r->email }}</a></td>
                        <td>{{ $r->phone }}</td>
                        <td>{{ $r->spots }}</td>
                        <td>{{ __('events.registration_statuses.'.$r->status) }}</td>
                        <td>
                            @foreach (array_diff(\App\Models\EventRegistration::STATUSES, [$r->status]) as $next)
                                <form method="post" action="{{ route('dashboard.events.registrations.update', [$event->id, $r->id]) }}" style="display:inline">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $next }}">
                                    <button type="submit">{{ __('events.dashboard.set_'.$next) }}</button>
                                </form>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-dashboard.hub>
