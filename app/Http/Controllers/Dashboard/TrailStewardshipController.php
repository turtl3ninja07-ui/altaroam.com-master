<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteTimelineEntry;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Partner trail stewardship ("Μονοπάτια μας" tab of the EcoSystem dashboard).
 *
 * Managers of an organization (Organization::isManagedBy, plus platform staff)
 * update ONLY the Trail Passport fields of the routes the organization manages
 * (routes.managed_by_organization_id). Content and publication status are never
 * touched. Every change appends a route timeline entry (with organization_id)
 * and a route meta `changelog` entry.
 */
class TrailStewardshipController extends Controller
{
    /** Enum values: spec 02-data-model §1.2 (ar_trail_status / ar_trail_condition / ar_trail_marking). */
    public const STATUS = ['unknown', 'development', 'open', 'partially_open', 'closed', 'seasonal'];

    public const CONDITION = ['unknown', 'excellent', 'good', 'fair', 'difficult', 'dangerous'];

    public const MARKING = ['unknown', 'none', 'excellent', 'good', 'missing', 'maintenance'];

    public const DATES = ['last_inspection_at', 'last_maintenance_at', 'next_inspection_at'];

    /** The whitelist: nothing else on the route can be changed from here. */
    public const FIELDS = ['trail_status', 'trail_condition', 'trail_marking', 'trail_warning', 'last_inspection_at', 'last_maintenance_at', 'next_inspection_at'];

    private const CHANGELOG_LIMIT = 50;

    public function update(Request $request, Organization $organization, Route $trail): RedirectResponse
    {
        $user = $request->user();
        abort_unless(self::canSteward($user, $organization), 403, __('dashboard.eco.no_access'));
        abort_unless((int) $trail->managed_by_organization_id === (int) $organization->id, 404);

        $back = route('ecosystem.dashboard.edit', $organization->id).'#trails';
        $validator = validator($request->all(), [
            'trail_status' => ['required', Rule::in(self::STATUS)],
            'trail_condition' => ['required', Rule::in(self::CONDITION)],
            'trail_marking' => ['required', Rule::in(self::MARKING)],
            'trail_warning' => ['nullable', 'string', 'max:1000'],
            'last_inspection_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'last_maintenance_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'next_inspection_at' => ['nullable', 'date_format:Y-m-d'],
        ], [], __('stewardship.fields'));
        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator, 'stewardship')->withInput()->with('stewardship_route', $trail->id);
        }
        $data = collect($validator->validated())->only(self::FIELDS)->all();
        $data['trail_warning'] = filled($data['trail_warning'] ?? null) ? trim(strip_tags($data['trail_warning'])) : null;

        $changes = [];
        foreach (self::FIELDS as $field) {
            $old = self::plain($trail, $field);
            $new = $data[$field] ?? null;
            $new = $new === '' ? null : $new;
            if ($old !== $new) {
                $changes[$field] = ['from' => $old, 'to' => $new];
            }
        }
        if (! $changes) {
            return redirect()->to($back)->with('status', __('stewardship.no_changes'));
        }

        DB::transaction(function () use ($trail, $organization, $user, $changes) {
            foreach ($changes as $field => $change) {
                $trail->{$field} = $change['to'];
            }
            $meta = is_array($trail->meta) ? $trail->meta : [];
            $meta['changelog'] = array_slice(array_merge($meta['changelog'] ?? [], [[
                'at' => now()->toIso8601String(),
                'by' => $user->id,
                'organization_id' => $organization->id,
                'source' => 'ecosystem-stewardship',
                'changes' => $changes,
            ]]), -self::CHANGELOG_LIMIT);
            $trail->meta = $meta;
            $trail->save();

            RouteTimelineEntry::create([
                'route_id' => $trail->id,
                'organization_id' => $organization->id,
                'date' => now()->toDateString(),
                'title' => __('stewardship.timeline_title', [], 'el'),
                'description' => self::describe($changes),
                'position' => (int) RouteTimelineEntry::where('route_id', $trail->id)->max('position') + 1,
            ]);
        });

        return redirect()->to($back)->with('status', __('stewardship.saved', ['title' => $trail->title]));
    }

    public static function canSteward(?User $user, Organization $organization): bool
    {
        return $user && ($user->canModerate() || $organization->isManagedBy($user));
    }

    /** Current value as the form/validator sees it (dates as Y-m-d strings). */
    public static function plain(Route $trail, string $field): ?string
    {
        $value = $trail->{$field};
        if ($value instanceof Carbon || $value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return $value === null || $value === '' ? null : (string) $value;
    }

    /** Greek summary for the public timeline ("Κατάσταση: Ανοιχτή → Κλειστή · …"). */
    private static function describe(array $changes): string
    {
        $labels = __('stewardship.fields', [], 'el');
        $value = function (string $field, ?string $v) {
            if ($v === null) {
                return '—';
            }

            return match ($field) {
                'trail_status' => __("routes.status.{$v}", [], 'el'),
                'trail_condition' => __("routes.condition.{$v}", [], 'el'),
                'trail_marking' => __("routes.marking.{$v}", [], 'el'),
                'trail_warning' => Str::limit($v, 160),
                default => Carbon::parse($v)->format('d/m/Y'),
            };
        };

        return collect($changes)->map(fn ($c, $field) => ($labels[$field] ?? $field).': '.$value($field, $c['from']).' → '.$value($field, $c['to']))
            ->implode(' · ');
    }
}
