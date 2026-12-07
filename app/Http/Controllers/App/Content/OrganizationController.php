<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\OrganizationResource;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Support\AppApi\Lookup;
use App\Support\Community\Ecosystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * EcoSystem organisations (clubs, NGOs, communities) and joining them.
 *
 * @tags Organisations
 */
class OrganizationController extends Controller
{
    /**
     * Listed organisations, newest first, optionally by type or category slug and text.
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            /** Organisation type slug (club, organization, …). */
            'type' => ['nullable', 'string', 'max:60'],
            /** Category slug (hiking, environment, …). */
            'category' => ['nullable', 'string', 'max:60'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = Ecosystem::listed()->with(['translations', 'types', 'categories', 'logo', 'hero'])
            ->when($data['type'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('types', fn (Builder $t) => $t->where('slug', $slug)))
            ->when($data['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('categories', fn (Builder $c) => $c->where('slug', $slug)))
            ->when(filled($data['q'] ?? null), function (Builder $q) use ($data) {
                $like = '%'.addcslashes(trim($data['q']), '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('title', 'like', $like)->orWhere('subtitle', 'like', $like)->orWhere('location', 'like', $like)
                    ->orWhereHas('translations', fn (Builder $t) => $t->whereIn('field', ['title', 'subtitle', 'location'])->where('value', 'like', $like)));
            })
            ->latest('created_at')->latest('id');

        return OrganizationResource::collection($query->paginate(Lookup::perPage($request))->withQueryString());
    }

    /**
     * An organisation profile: texts, stats, members, gallery, connected routes and guides,
     * and (with a token) the viewer's membership.
     *
     * @unauthenticated
     */
    public function show(string $organization): OrganizationResource
    {
        return OrganizationResource::detail($this->find($organization));
    }

    /**
     * Ask to join an organisation as a member or volunteer. The request stays pending
     * until the organisation's managers approve it (same flow as the website).
     */
    public function join(Request $request, string $organization): JsonResponse
    {
        $org = $this->find($organization);
        $data = $request->validate(['role' => ['nullable', 'in:member,volunteer']]);

        ['member' => $member, 'message' => $message] = Ecosystem::requestJoin($org, $request->user(), $data['role'] ?? null);

        return response()->json([
            'data' => ['organization_id' => (int) $org->id, 'role' => $member->role, 'status' => $member->status],
            'message' => $message,
        ], $member->wasRecentlyCreated ? 201 : 200);
    }

    /** My memberships (any status) with their organisations. */
    public function mine(Request $request): JsonResponse
    {
        $memberships = OrganizationMember::where('user_id', $request->user()->id)
            ->orderByDesc('joined_at')->orderByDesc('id')->get();
        $organizations = Organization::with(['translations', 'types', 'categories', 'logo', 'hero'])
            ->whereIn('id', $memberships->pluck('organization_id'))->get()->keyBy('id');

        return response()->json(['data' => $memberships
            ->filter(fn (OrganizationMember $m) => $organizations->has($m->organization_id))
            ->map(fn (OrganizationMember $m) => [
                'role' => $m->role,
                'role_label' => Ecosystem::roleName($m->role),
                /** pending | approved | rejected */
                'status' => $m->status,
                'joined_at' => $m->joined_at?->toAtomString(),
                'organization' => (new OrganizationResource($organizations[$m->organization_id]))->resolve($request),
            ])->values()]);
    }

    /** A public organisation by id or slug, else 404. */
    private function find(string $key): Organization
    {
        /** @var Organization $org */
        $org = Lookup::find(Organization::query()->with(['translations', 'types', 'categories', 'logo', 'hero']), $key);
        abort_unless(Ecosystem::isPublic($org), 404);

        return $org;
    }
}
