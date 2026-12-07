<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\RefugeAvailability;
use App\Models\RefugeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Refuge manager dashboard: the refuges a user manages (assigned directly or
 * through an EcoSystem organisation; platform staff see all), their stay
 * requests (mark answered / archive) and the availability calendar.
 */
class RefugeManagerController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $refuges = self::managedQuery($user)
            ->withCount(['stayRequests as new_requests_count' => fn ($q) => $q->where('status', 'new')])
            ->orderByDesc('new_requests_count')->orderBy('title')
            ->paginate(30);

        return view('dashboard.refuges.index', compact('user', 'refuges'));
    }

    public function show(Request $request, Refuge $refuge): View
    {
        $user = $request->user();
        abort_unless($refuge->isManagedBy($user), 403);

        $status = in_array($request->query('status'), RefugeRequest::STATUSES, true) ? $request->query('status') : 'new';
        $requests = $refuge->stayRequests()->where('status', $status)
            ->orderBy($status === 'new' ? 'arrival_date' : 'updated_at', $status === 'new' ? 'asc' : 'desc')
            ->paginate(20)->withQueryString();
        $counts = $refuge->stayRequests()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $availabilities = $refuge->availabilities()->where('ends_on', '>=', today()->subMonths(2)->toDateString())->get();

        return view('dashboard.refuges.show', compact('user', 'refuge', 'requests', 'counts', 'status', 'availabilities'));
    }

    public function updateRequest(Request $request, Refuge $refuge, RefugeRequest $stay): RedirectResponse
    {
        abort_unless($refuge->isManagedBy($request->user()) && (int) $stay->refuge_id === (int) $refuge->id, 403);
        $data = $request->validate(['status' => ['required', Rule::in(RefugeRequest::STATUSES)]]);

        $stay->update([
            'status' => $data['status'],
            'answered_at' => $data['status'] === 'answered' ? now() : ($data['status'] === 'new' ? null : $stay->answered_at),
            'answered_by' => $data['status'] === 'answered' ? $request->user()->id : ($data['status'] === 'new' ? null : $stay->answered_by),
        ]);

        return back()->with('status', __('stays.dashboard.request_updated'));
    }

    public function storeAvailability(Request $request, Refuge $refuge): RedirectResponse
    {
        abort_unless($refuge->isManagedBy($request->user()), 403);
        $data = $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subMonth()->toDateString()],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:'.today()->addYears(2)->toDateString()],
            'status' => ['required', Rule::in(RefugeAvailability::STATUSES)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [], [
            'starts_on' => __('stays.dashboard.from'),
            'ends_on' => __('stays.dashboard.to'),
            'status' => __('stays.dashboard.status'),
            'note' => __('stays.dashboard.note'),
        ]);

        $refuge->availabilities()->create($data + ['created_by' => $request->user()->id, 'note' => filled($data['note'] ?? null) ? strip_tags($data['note']) : null]);

        return back()->with('status', __('stays.dashboard.range_added'));
    }

    public function destroyAvailability(Request $request, Refuge $refuge, RefugeAvailability $availability): RedirectResponse
    {
        abort_unless($refuge->isManagedBy($request->user()) && (int) $availability->refuge_id === (int) $refuge->id, 403);
        $availability->delete();

        return back()->with('status', __('stays.dashboard.range_removed'));
    }

    /** Refuges a user may manage (staff: all). */
    public static function managedQuery(User $user): Builder
    {
        $query = Refuge::query()->with('translations');
        if ($user->canModerate()) {
            return $query;
        }
        $orgIds = Organization::query()
            ->whereHas('members', fn ($q) => $q->where('users.id', $user->id)
                ->where('organization_members.status', 'approved')
                ->whereIn('organization_members.role', Organization::MANAGER_ROLES))
            ->pluck('id');

        return $query->where(fn ($q) => $q->where('manager_user_id', $user->id)->orWhereIn('manager_organization_id', $orgIds));
    }

    public static function managesAny(User $user): bool
    {
        return $user->canModerate() || self::managedQuery($user)->exists();
    }
}
