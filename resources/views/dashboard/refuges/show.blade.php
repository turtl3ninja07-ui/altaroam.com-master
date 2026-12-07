@php($statusLabels = ['open' => __('stays.status.open'), 'closed' => __('stays.status.closed'), 'full' => __('stays.status.full')])
<x-dashboard.hub :title="$refuge->tr('title')" section="refuges" :user="$user">
    <div class="ar-section-head">
        <div>
            <a href="{{ route('dashboard.refuges.index') }}">← {{ __('stays.dashboard.title') }}</a>
            <h1>{{ $refuge->tr('title') }}</h1>
            <p class="ar-dashboard-subtitle">{{ __('stays.dashboard.routing', ['email' => $refuge->stayRequestEmail() ?: '—']) }}</p>
        </div>
        @if ($refuge->status === 'published')
            <a class="ar-hero-cta" href="{{ lroute('refuges.show', $refuge) }}#stay-request" target="_blank" rel="noopener">{{ __('dashboard.routes.view') }} ↗</a>
        @endif
    </div>

    <div class="ar-hub-card">
        <h2>{{ __('stays.dashboard.requests') }}</h2>
        <div class="ar-filter-pills">
            @foreach (\App\Models\RefugeRequest::STATUSES as $key)
                <a @class(['active' => $status === $key]) href="{{ route('dashboard.refuges.show', [$refuge->id, 'status' => $key]) }}">
                    {{ __('stays.request_statuses.'.$key) }} <em>{{ (int) ($counts[$key] ?? 0) }}</em>
                </a>
            @endforeach
        </div>

        @forelse ($requests as $stay)
            <article class="ar-route-card ar-stay-request-card">
                <div>
                    <h3>{{ $stay->arrival_date->format('d/m/Y') }} → {{ $stay->departureDate()->format('d/m/Y') }} · {{ trans_choice('stays.dashboard.people', $stay->people, ['count' => $stay->people]) }}</h3>
                    <div class="ar-route-meta">
                        <strong>{{ $stay->name }}</strong>
                        <a href="mailto:{{ $stay->email }}?subject={{ rawurlencode($refuge->tr('title').' – '.$stay->arrival_date->format('d/m/Y')) }}">{{ $stay->email }}</a>
                        @if ($stay->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $stay->phone) }}">{{ $stay->phone }}</a>@endif
                        <small>{{ __('stays.dashboard.received', ['date' => $stay->created_at->format('d/m/Y H:i')]) }} · {{ strtoupper($stay->locale) }}</small>
                    </div>
                    @if ($stay->message)
                        <p class="ar-stay-request-message">{{ $stay->message }}</p>
                    @endif
                    @if ($stay->status === 'answered' && $stay->answered_at)
                        <small>{{ __('stays.dashboard.answered_on', ['date' => $stay->answered_at->format('d/m/Y H:i')]) }}</small>
                    @endif
                </div>
                <div class="ar-route-actions">
                    @foreach (array_diff(\App\Models\RefugeRequest::STATUSES, [$stay->status]) as $next)
                        <form method="post" action="{{ route('dashboard.refuges.requests.update', [$refuge->id, $stay->id]) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $next }}">
                            <button type="submit" @class(['ar-btn' => $next === 'answered'])>{{ __('stays.dashboard.mark_'.$next) }}</button>
                        </form>
                    @endforeach
                </div>
            </article>
        @empty
            <p class="ar-empty">{{ __('stays.dashboard.no_requests') }}</p>
        @endforelse
        {{ $requests->links() }}
    </div>

    <div class="ar-hub-card">
        <h2>{{ __('stays.dashboard.calendar') }}</h2>
        <p class="ar-help">{{ __('stays.dashboard.calendar_help') }}</p>

        <form method="post" action="{{ route('dashboard.refuges.availability.store', $refuge->id) }}" class="ar-route-form">
            @csrf
            <div class="ar-form-grid">
                <div><label for="av-from">{{ __('stays.dashboard.from') }} *</label><input id="av-from" type="date" name="starts_on" value="{{ old('starts_on') }}" required></div>
                <div><label for="av-to">{{ __('stays.dashboard.to') }} *</label><input id="av-to" type="date" name="ends_on" value="{{ old('ends_on') }}" required></div>
                <div>
                    <label for="av-status">{{ __('stays.dashboard.status') }} *</label>
                    <select id="av-status" name="status">
                        @foreach ($statusLabels as $key => $label)
                            <option value="{{ $key }}" @selected(old('status') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label for="av-note">{{ __('stays.dashboard.note') }}</label><input id="av-note" type="text" name="note" value="{{ old('note') }}" maxlength="255"></div>
            </div>
            <button type="submit" class="ar-btn">{{ __('stays.dashboard.add_range') }}</button>
        </form>

        @if ($availabilities->isNotEmpty())
            <table class="ar-table">
                <thead><tr><th>{{ __('stays.dashboard.from') }}</th><th>{{ __('stays.dashboard.to') }}</th><th>{{ __('stays.dashboard.status') }}</th><th>{{ __('stays.dashboard.note') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($availabilities as $range)
                        <tr>
                            <td>{{ $range->starts_on->format('d/m/Y') }}</td>
                            <td>{{ $range->ends_on->format('d/m/Y') }}</td>
                            <td><span class="ar-stay-pill is-{{ $range->status }}">{{ $statusLabels[$range->status] ?? $range->status }}</span></td>
                            <td>{{ $range->note }}</td>
                            <td>
                                <form method="post" action="{{ route('dashboard.refuges.availability.destroy', [$refuge->id, $range->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" aria-label="{{ __('stays.dashboard.remove') }}">✕</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-dashboard.hub>
