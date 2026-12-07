<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Setting;
use App\Support\Community\Ecosystem;
use App\Support\Community\Img;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public EcoSystem pages (AltaRoam-EcoSystem archive + single templates). */
class EcosystemController extends Controller
{
    public function index(Request $request): View
    {
        $organizations = Ecosystem::listed()
            ->with(['translations', 'types', 'categories', 'logo', 'hero'])
            ->latest('created_at')
            ->get();

        $types = $organizations->flatMap->types->unique('id')->sortBy(fn ($t) => [$t->sort, $t->name])->values();
        $categories = $organizations->flatMap->categories->unique('id')->sortBy(fn ($c) => [$c->sort, $c->name])->values();

        return view('ecosystem.index', [
            'organizations' => $organizations,
            'types' => $types,
            'categories' => $categories,
            'heroImage' => (Setting::get('ecosystem.archive_hero') ? Img::any(Setting::get('ecosystem.archive_hero')) : asset('images/site/eco.webp'))
                ?? Img::media($organizations->first(fn ($o) => $o->hero)?->hero, 'large'),
        ]);
    }

    public function show(Request $request, Organization $organization): View
    {
        $preview = $this->previewMode($request, $organization);

        $organization->load(['translations', 'types', 'categories', 'logo', 'hero']);

        $membership = $request->user()
            ? OrganizationMember::where('organization_id', $organization->id)->where('user_id', $request->user()->id)->first()
            : null;

        return view('ecosystem.show', [
            'organization' => $organization,
            'profile' => Ecosystem::profile($organization),
            'preview' => $preview,
            'membership' => $membership,
        ]);
    }

    /**
     * Request to join a profile: stores a pending organization_members row that
     * the profile's managers approve from the EcoSystem dashboard.
     * Route: POST ecosystem/{organization:slug}/join (name ecosystem.join).
     */
    public function join(Request $request, Organization $organization): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $back = lroute('ecosystem.show', $organization);

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'login' => true, 'message' => __('ecosystem.join_login')], 401)
                : redirect()->to($back.'?login=1');
        }
        abort_unless(Ecosystem::isPublic($organization), 404);

        $data = $request->validate(['role' => ['nullable', 'in:member,volunteer']]);

        ['member' => $member, 'message' => $message] = Ecosystem::requestJoin($organization, $user, $data['role'] ?? null);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'status' => $member->status, 'message' => $message])
            : redirect()->to($back)->with('ecosystem_join', $message);
    }

    /**
     * Drafts and demo profiles are 404 unless the request carries the profile's
     * demo token (?demo=…) or comes from someone who manages it.
     */
    private function previewMode(Request $request, Organization $organization): bool
    {
        if (Ecosystem::isPublic($organization)) {
            return false;
        }

        $token = (string) $request->query('demo', '');
        $authorized = ($organization->demo_token && $token !== '' && hash_equals($organization->demo_token, $token))
            || $organization->isManagedBy($request->user())
            || (bool) $request->user()?->canModerate();

        abort_unless($authorized, 404);

        return true;
    }
}
