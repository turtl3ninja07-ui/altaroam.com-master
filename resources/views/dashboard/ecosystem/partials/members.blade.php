@php use App\Support\Community\Img; use App\Support\Community\Ecosystem; @endphp
<section class="ar-members">
    <div class="ar-block-head">
        <h2>{{ __('dashboard.eco.tabs.members') }} <em>{{ $members->where('pivot.status', 'approved')->count() }}</em></h2>
    </div>

    @unless ($canMembers)
        <p class="ar-help">{{ __('dashboard.eco.members.read_only') }}</p>
    @endunless

    @if ($pendingCount)
        <h3 class="ar-form-subhead">{{ __('dashboard.eco.members.pending') }}</h3>
        <ul class="ar-member-list">
            @foreach ($members->where('pivot.status', 'pending') as $member)
                <li class="ar-member-row is-pending">
                    <img src="{{ Img::avatar($member, 64) }}" alt="">
                    <div><strong>{{ $member->display_name }}</strong><small>{{ Ecosystem::roleName($member->pivot->role) }} · {{ $member->pivot->joined_at ? \Illuminate\Support\Carbon::parse($member->pivot->joined_at)->format('d/m/Y') : '' }}</small></div>
                    @if ($canMembers)
                        <div class="ar-member-actions">
                            <form method="post" action="{{ route('ecosystem.dashboard.members.approve', [$organization->id, $member->pivot->id]) }}">@csrf<button type="submit" class="ar-btn">{{ __('dashboard.eco.members.approve') }}</button></form>
                            <form method="post" action="{{ route('ecosystem.dashboard.members.reject', [$organization->id, $member->pivot->id]) }}">@csrf<button type="submit" class="ar-btn ar-btn-ghost">{{ __('dashboard.eco.members.reject') }}</button></form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <h3 class="ar-form-subhead">{{ __('dashboard.eco.members.approved') }}</h3>
    @if ($members->where('pivot.status', 'approved')->isEmpty())
        <p class="ar-help">{{ __('dashboard.eco.members.none') }}</p>
    @else
        <ul class="ar-member-list">
            @foreach ($members->where('pivot.status', 'approved') as $member)
                <li class="ar-member-row">
                    <img src="{{ Img::avatar($member, 64) }}" alt="">
                    <div><strong>{{ $member->display_name }}</strong><small>{{ $canMembers ? $member->email : Ecosystem::roleName($member->pivot->role) }}</small></div>
                    @php $locked = ! $canMembers || ($member->id === $user->id && ! $isPlatform) || ($member->pivot->role === 'owner' && ! in_array('owner', $assignableRoles, true)); @endphp
                    @if ($locked)
                        <span class="ar-status-chip">{{ Ecosystem::roleName($member->pivot->role) }}</span>
                    @else
                        <div class="ar-member-actions">
                            <form method="post" action="{{ route('ecosystem.dashboard.members.update', [$organization->id, $member->pivot->id]) }}" class="ar-inline-form">
                                @csrf @method('PATCH')
                                <select name="role" onchange="this.form.submit()" aria-label="{{ __('dashboard.eco.members.role') }}">
                                    @foreach ($assignableRoles as $r)<option value="{{ $r }}" @selected($member->pivot->role === $r)>{{ Ecosystem::roleName($r) }}</option>@endforeach
                                </select>
                            </form>
                            <form method="post" action="{{ route('ecosystem.dashboard.members.destroy', [$organization->id, $member->pivot->id]) }}" onsubmit="return confirm(@js(__('dashboard.eco.members.confirm_remove')))">
                                @csrf @method('DELETE')
                                <button type="submit" class="ar-btn ar-btn-ghost">{{ __('dashboard.form.remove') }}</button>
                            </form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canMembers)
        <form method="post" action="{{ route('ecosystem.dashboard.members.store', $organization->id) }}" class="ar-route-form ar-member-add">
            @csrf
            <h3 class="ar-form-subhead">{{ __('dashboard.eco.members.add') }}</h3>
            <div class="ar-form-grid">
                <div><label for="m-id">{{ __('dashboard.eco.members.identifier') }}</label><input id="m-id" type="text" name="identifier" required value="{{ old('identifier') }}"></div>
                <div>
                    <label for="m-role">{{ __('dashboard.eco.members.role') }}</label>
                    <select id="m-role" name="role">@foreach ($assignableRoles as $r)<option value="{{ $r }}" @selected($r === 'member')>{{ Ecosystem::roleName($r) }}</option>@endforeach</select>
                </div>
            </div>
            <button type="submit">{{ __('dashboard.eco.members.add_button') }}</button>
        </form>
    @endif
</section>
