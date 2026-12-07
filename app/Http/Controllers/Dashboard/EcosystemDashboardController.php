<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Guide;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationCategory;
use App\Models\OrganizationMember;
use App\Models\OrganizationType;
use App\Models\User;
use App\Support\Community\Ecosystem;
use App\Support\Community\Img;
use App\Support\Dashboard\OrganizationForm;
use App\Support\Dashboard\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Front-end EcoSystem Dashboard (legacy [altaroam_ecosystem_dashboard]).
 *
 * Access: platform staff (editors/admins) see every profile; members with an
 * approved owner/admin/moderator/editor membership see theirs
 * (Organization::isManagedBy). Permission split (fixes spec 04 §B.9 gaps):
 * owner/admin/platform manage members and the publication status;
 * editor/moderator edit content only. Only platform staff create profiles,
 * feature them on the homepage or delete them.
 */
class EcosystemDashboardController extends Controller
{
    public const MEMBER_ROLES = ['member', 'volunteer', 'moderator', 'editor', 'admin', 'owner'];

    public function index(Request $request): View|RedirectResponse
    {
        if (ctype_digit((string) $request->query('eco_edit'))) {
            return redirect()->route('ecosystem.dashboard.edit', (int) $request->query('eco_edit'));
        }
        if ($request->query('eco_new')) {
            return redirect()->route('ecosystem.dashboard.create');
        }

        $user = $request->user();
        $all = $this->profiles($user);
        $status = in_array($request->query('eco_status'), ['published', 'draft', 'demo', 'hidden'], true) ? $request->query('eco_status') : 'all';

        return view('dashboard.ecosystem.index', [
            'user' => $user,
            'profiles' => $status === 'all' ? $all : $all->where('dashboard_status', $status)->values(),
            'allProfiles' => $all,
            'status' => $status,
            'isPlatform' => $this->isPlatform($user),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($this->isPlatform($request->user()), 403);

        return $this->form($request, new Organization(['dashboard_status' => 'draft', 'connected_mode' => 'auto', 'living_profile_mode' => 'hide', 'partner_level' => 'Listed']));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->isPlatform($user), 403);
        $request->validate(['title' => ['required', 'string', 'max:255']]);

        $organization = DB::transaction(function () use ($request, $user) {
            $organization = Organization::create([
                'title' => trim(strip_tags($request->input('title'))),
                'slug' => 'tmp-'.Str::lower(Str::random(20)),
                'status' => 'draft',
                'dashboard_status' => 'draft',
                'owner_user_id' => $user->id,
            ]);
            OrganizationMember::create(['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => 'owner', 'status' => 'approved', 'joined_at' => now()]);
            $this->save($request, $organization, $user, false);

            return $organization;
        });

        return redirect()->route('ecosystem.dashboard.edit', $organization->id)->with('status', __('dashboard.eco.messages.created'));
    }

    public function edit(Request $request, Organization $organization): View
    {
        $this->authorizeManage($request->user(), $organization);

        return $this->form($request, $organization);
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeManage($user, $organization);

        $action = DB::transaction(function () use ($request, $organization, $user) {
            OrganizationForm::backup($organization, 'dashboard:'.($request->input('action') ?: 'save'));

            return $this->save($request, $organization, $user, true);
        });

        $message = match ($action) {
            'draft' => 'saved_draft',
            'hide' => 'hidden',
            'demo' => 'demo',
            default => 'saved',
        };

        return redirect()->route('ecosystem.dashboard.edit', $organization->id)->with('status', __("dashboard.eco.messages.{$message}"));
    }

    public function destroy(Request $request, Organization $organization): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->isPlatform($user) || $this->role($user, $organization) === 'owner', 403);
        OrganizationForm::backup($organization, 'dashboard:delete');
        $organization->delete();

        return redirect()->route('ecosystem.dashboard')->with('status', __('dashboard.eco.messages.deleted'));
    }

    /** Gallery upload (replaces the unsigned Cloudinary browser upload). */
    public function uploadImage(Request $request, Organization $organization): JsonResponse
    {
        $this->authorizeManage($request->user(), $organization);
        $request->validate(['image' => Uploads::imageRules(true)]);
        try {
            $media = Uploads::storeImage($request->file('image'), $request->user(), $organization, 'ecosystem-gallery');
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['image' => __('dashboard.errors.image_invalid')]);
        }

        return response()->json(['ok' => true, 'id' => $media->id, 'key' => "media:{$media->id}", 'url' => upload_url($media->path)]);
    }

    // ---- Members -------------------------------------------------------

    public function addMember(Request $request, Organization $organization): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeMembers($user, $organization);
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:191'],
            'role' => ['required', Rule::in($this->assignableRoles($user, $organization))],
        ]);
        $target = User::where('email', $data['identifier'])->orWhere('username', $data['identifier'])->first();
        if (! $target) {
            throw ValidationException::withMessages(['identifier' => __('dashboard.eco.members.user_not_found')]);
        }
        // Re-adding an existing member must not bypass the row checks (e.g. an admin demoting the owner)
        if ($existing = OrganizationMember::where('organization_id', $organization->id)->where('user_id', $target->id)->first()) {
            $this->authorizeMemberRow($user, $organization, $existing);
        }
        OrganizationMember::updateOrCreate(
            ['organization_id' => $organization->id, 'user_id' => $target->id],
            ['role' => $data['role'], 'status' => 'approved', 'joined_at' => now()],
        );

        return $this->backToMembers($organization, 'member_added');
    }

    public function updateMember(Request $request, Organization $organization, OrganizationMember $member): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeMemberRow($user, $organization, $member);
        $data = $request->validate(['role' => ['required', Rule::in($this->assignableRoles($user, $organization))]]);
        $member->update(['role' => $data['role']]);

        return $this->backToMembers($organization, 'member_updated');
    }

    public function approveMember(Request $request, Organization $organization, OrganizationMember $member): RedirectResponse
    {
        $this->authorizeMemberRow($request->user(), $organization, $member);
        $member->update(['status' => 'approved', 'joined_at' => $member->joined_at ?? now()]);

        return $this->backToMembers($organization, 'member_approved');
    }

    public function rejectMember(Request $request, Organization $organization, OrganizationMember $member): RedirectResponse
    {
        $this->authorizeMemberRow($request->user(), $organization, $member);
        abort_unless($member->status === 'pending', 422);
        $member->delete();

        return $this->backToMembers($organization, 'member_rejected');
    }

    public function removeMember(Request $request, Organization $organization, OrganizationMember $member): RedirectResponse
    {
        $this->authorizeMemberRow($request->user(), $organization, $member);
        $member->delete();

        return $this->backToMembers($organization, 'member_removed');
    }

    // ---- Internals -----------------------------------------------------

    private function form(Request $request, Organization $organization): View
    {
        $user = $request->user();
        $organization->loadMissing(['translations', 'types', 'categories', 'logo', 'hero']);
        $exists = $organization->exists;
        $members = $exists
            ? $organization->members()->orderByRaw("FIELD(organization_members.status, 'pending') DESC")->orderBy('display_name')->get()
            : collect();
        $images = [];
        foreach (OrganizationForm::IMAGES as $image) {
            $id = $organization->{"{$image}_media_id"};
            $images[$image] = $id ? Img::any($id, 'medium') : null;
        }
        $gallery = collect(is_array($organization->gallery) ? $organization->gallery : [])
            ->map(fn ($g) => ['key' => is_numeric($g) ? 'media:'.(int) $g : (string) $g, 'url' => Img::any($g, 'medium')])
            ->filter(fn ($g) => $g['url'])->values();
        $role = $this->role($user, $organization);

        return view('dashboard.ecosystem.edit', [
            'user' => $user,
            'organization' => $organization,
            'exists' => $exists,
            'role' => $role,
            'isPlatform' => $this->isPlatform($user),
            'canMembers' => $exists && $this->canManageMembers($user, $organization),
            'canStatus' => ! $exists || $this->canManageMembers($user, $organization),
            'assignableRoles' => $exists ? $this->assignableRoles($user, $organization) : [],
            'members' => $members,
            'pendingCount' => $members->where('pivot.status', 'pending')->count(),
            'images' => $images,
            'gallery' => $gallery,
            'types' => OrganizationType::orderBy('sort')->orderBy('name')->get(),
            'categories' => OrganizationCategory::orderBy('sort')->orderBy('name')->get(),
            'profiles' => $this->profiles($user),
            'stats' => $exists ? [
                'routes' => $organization->managedRoutes()->where('status', 'published')->count(),
                'guides' => Guide::where('source_organization_id', $organization->id)->where('status', 'published')->count(),
                'members' => $members->where('pivot.status', 'approved')->count(),
            ] : null,
            'previewUrl' => $exists ? $this->previewUrl($organization) : null,
            'blocks' => collect(OrganizationForm::BLOCKS)->mapWithKeys(fn ($keys, $name) => [$name => collect(is_array($organization->{$name}) ? $organization->{$name} : [])
                ->filter(fn ($i) => is_array($i))->map(fn ($i) => array_merge($i, ['text' => $i['text'] ?? $i['description'] ?? '', 'resources' => array_values(array_filter((array) ($i['resources'] ?? []), 'is_array'))]))
                ->values()->all()])->all(),
        ]);
    }

    /** Apply the validated form; returns the action used. */
    private function save(Request $request, Organization $organization, User $user, bool $existing): string
    {
        $data = $request->validate(OrganizationForm::rules());
        $action = $data['action'] ?? 'save';
        $isPlatform = $this->isPlatform($user);
        $canStatus = ! $existing || $this->canManageMembers($user, $organization);

        $organization->title = trim(strip_tags($data['title']));
        if ($canStatus) {
            $organization->slug = OrganizationForm::slug($data['slug'] ?? null, $organization->title, $organization->id);
            $organization->profile_slug = $organization->slug;
        }
        foreach (OrganizationForm::TEXT as $field => $max) {
            $organization->{$field} = filled($data[$field] ?? null) ? trim(strip_tags($data[$field])) : null;
        }
        foreach (OrganizationForm::RICH as $field) {
            $organization->{$field} = OrganizationForm::rich($data[$field] ?? null);
        }
        $organization->partner_level = $data['partner_level'] ?? $organization->partner_level ?? 'Listed';
        $organization->focus_keywords = array_values(array_filter(array_map(fn ($k) => Str::limit(trim(strip_tags($k)), 60, ''), explode(',', (string) ($data['focus_keywords'] ?? '')))));
        $organization->main_cta_url = OrganizationForm::url($data['main_cta_url'] ?? null);
        $organization->volunteer_url = OrganizationForm::url($data['volunteer_url'] ?? null);
        $organization->email = $data['email'] ?? null;
        foreach (OrganizationForm::SOCIAL as $network) {
            $organization->{"{$network}_url"} = OrganizationForm::url($data["{$network}_url"] ?? null);
        }
        foreach (OrganizationForm::COUNTERS as $counter) {
            $organization->{"{$counter}_count"} = isset($data["{$counter}_count"]) ? (int) $data["{$counter}_count"] : null;
        }
        foreach (array_keys(OrganizationForm::BLOCKS) as $block) {
            if (array_key_exists($block, (array) ($data['blocks'] ?? []))) {
                $organization->{$block} = OrganizationForm::block($block, $data['blocks'][$block], (array) $organization->{$block});
            }
        }
        foreach (OrganizationForm::SECTIONS as $section) {
            $organization->{"show_{$section}"} = (bool) ($data['show'][$section] ?? false);
        }
        $organization->connected_mode = $data['connected_mode'] ?? 'auto';
        $organization->living_profile_mode = $data['living_profile_mode'] ?? 'hide';
        if ($isPlatform) {
            $organization->home_featured = (bool) ($data['home_featured'] ?? false);
            $organization->home_order = max(0, min(999, (int) ($data['home_order'] ?? 10)));
        }

        if ($canStatus) {
            $dashboardStatus = match ($action) {
                'draft' => 'draft',
                'hide' => 'hidden',
                'demo' => $isPlatform || $organization->dashboard_status === 'demo' ? 'demo' : 'published',
                default => 'published',
            };
            $organization->dashboard_status = $dashboardStatus;
            $organization->status = $dashboardStatus === 'draft' ? 'draft' : 'published';
            $organization->demo_mode = $dashboardStatus === 'demo';
            if ($organization->demo_mode && ! $organization->demo_token) {
                $organization->demo_token = Str::random(32);
            }
        } else {
            $action = 'save';
        }

        if (! empty($data['gallery_present'])) {
            $organization->gallery = $this->gallery((array) ($data['gallery'] ?? []), $organization, $user);
        }
        foreach (OrganizationForm::IMAGES as $image) {
            if ($request->boolean("remove_{$image}")) {
                $organization->{"{$image}_media_id"} = null;
            }
            $file = $request->file("{$image}_image");
            if ($file instanceof UploadedFile) {
                try {
                    $organization->{"{$image}_media_id"} = Uploads::storeImage($file, $user, $organization, "ecosystem-{$image}")->id;
                } catch (RuntimeException) {
                    throw ValidationException::withMessages(["{$image}_image" => __('dashboard.errors.image_invalid')]);
                }
            }
        }
        $organization->save();

        $organization->types()->sync(array_filter([(int) ($data['type_id'] ?? 0)]));
        $organization->categories()->sync(array_filter([(int) ($data['category_id'] ?? 0)]));
        foreach ((array) ($data['en'] ?? []) as $field => $value) {
            if (in_array($field, $organization->translatableFields(), true) && ! $organization->isJsonTranslatable($field)) {
                $value = in_array($field, OrganizationForm::RICH, true) ? OrganizationForm::rich($value) : (filled($value) ? trim(strip_tags($value)) : null);
                $organization->setTranslation('en', $field, $value);
            }
        }

        return $action;
    }

    /** Gallery keys → stored values (media id ints, or kept legacy URLs). */
    private function gallery(array $items, Organization $organization, User $user): array
    {
        $existing = collect(is_array($organization->gallery) ? $organization->gallery : [])->map(fn ($g) => (string) $g);
        $ids = collect($items)->map(fn ($i) => preg_match('/^media:(\d+)$/', (string) $i, $m) ? (int) $m[1] : null)->filter();
        $media = $ids->isNotEmpty() ? Media::whereIn('id', $ids)->get()->keyBy('id') : collect();

        return collect($items)->map(function ($item) use ($existing, $media, $user) {
            $item = trim((string) $item);
            if (preg_match('/^media:(\d+)$/', $item, $m)) {
                $row = $media->get((int) $m[1]);

                return $row && ((int) $row->uploaded_by === $user->id || $existing->contains((string) $row->id) || $this->isPlatform($user)) ? $row->id : null;
            }

            return $existing->contains($item) || (preg_match('#^https://#i', $item) && filter_var($item, FILTER_VALIDATE_URL)) ? $item : null;
        })->filter()->unique()->take(OrganizationForm::MAX_GALLERY)->values()->all();
    }

    private function previewUrl(Organization $organization): string
    {
        $url = lroute('ecosystem.show', $organization);

        return Ecosystem::isPublic($organization) || ! $organization->demo_token ? $url : $url.'?demo='.$organization->demo_token;
    }

    /** Profiles listed in the sidebar/overview. */
    private function profiles(User $user): Collection
    {
        $query = Organization::query()->with('logo')->orderBy('title');
        if (! $this->isPlatform($user)) {
            $query->whereHas('members', fn ($q) => $q->where('users.id', $user->id)
                ->where('organization_members.status', 'approved')
                ->whereIn('organization_members.role', Organization::MANAGER_ROLES));
        }

        return $query->get();
    }

    /** Platform staff (legacy manage_options || edit_others_posts). */
    private function isPlatform(User $user): bool
    {
        return $user->canModerate();
    }

    private function role(User $user, Organization $organization): ?string
    {
        if (! $organization->exists) {
            return null;
        }

        return OrganizationMember::where('organization_id', $organization->id)->where('user_id', $user->id)
            ->where('status', 'approved')->value('role');
    }

    private function canManageMembers(User $user, Organization $organization): bool
    {
        return $this->isPlatform($user) || in_array($this->role($user, $organization), ['owner', 'admin'], true);
    }

    /** Only owners and platform staff can hand out or change the owner role. */
    private function assignableRoles(User $user, Organization $organization): array
    {
        return $this->isPlatform($user) || $this->role($user, $organization) === 'owner'
            ? self::MEMBER_ROLES
            : array_values(array_diff(self::MEMBER_ROLES, ['owner']));
    }

    private function authorizeManage(User $user, Organization $organization): void
    {
        abort_unless($this->isPlatform($user) || $organization->isManagedBy($user), 403, __('dashboard.eco.no_access'));
    }

    private function authorizeMembers(User $user, Organization $organization): void
    {
        abort_unless($this->canManageMembers($user, $organization), 403);
    }

    private function authorizeMemberRow(User $user, Organization $organization, OrganizationMember $member): void
    {
        $this->authorizeMembers($user, $organization);
        abort_unless((int) $member->organization_id === (int) $organization->id, 404);
        // Nobody edits their own membership here, and only owners/platform touch an owner's row
        abort_if((int) $member->user_id === $user->id && ! $this->isPlatform($user), 403);
        abort_if($member->role === 'owner' && ! in_array('owner', $this->assignableRoles($user, $organization), true), 403);
    }

    private function backToMembers(Organization $organization, string $message): RedirectResponse
    {
        return redirect()->to(route('ecosystem.dashboard.edit', $organization->id).'#members')->with('status', __("dashboard.eco.messages.{$message}"));
    }
}
