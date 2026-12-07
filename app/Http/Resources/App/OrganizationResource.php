<?php

namespace App\Http\Resources\App;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Support\AppApi\Viewer;
use App\Support\Community\Ecosystem;
use App\Support\Community\Img;
use App\Support\RoutePresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An EcoSystem organisation (club, NGO, community…). The detail adds the profile
 * texts, stats, members, gallery, connected content and the viewer's membership.
 *
 * @mixin Organization
 */
class OrganizationResource extends JsonResource
{
    private bool $detail = false;

    public static function detail(Organization $organization): self
    {
        $resource = new self($organization);
        $resource->detail = true;

        return $resource;
    }

    public function toArray(Request $request): array
    {
        /** @var Organization $org */
        $org = $this->resource;
        $type = Ecosystem::primaryType($org);

        return [
            'id' => (int) $org->id,
            'slug' => (string) $org->slug,
            'title' => (string) RoutePresenter::plain($org->tr('title')),
            'subtitle' => RoutePresenter::plain($org->tr('subtitle')) ?: null,
            'type' => ['slug' => $type?->slug ?? 'ecosystem', 'name' => Ecosystem::typeName($type, __('ecosystem.profile_fallback_type'))],
            'category' => Ecosystem::categoryName(Ecosystem::primaryCategory($org)),
            'location' => $org->tr('location') ?: null,
            'logo' => Img::media($org->logo, 'large'),
            'hero' => Img::media($org->hero, 'large'),
            'url' => lroute('ecosystem.show', $org),
            $this->mergeWhen($this->detail, fn () => $this->details($org, $request)),
        ];
    }

    private function details(Organization $org, Request $request): array
    {
        $profile = Ecosystem::profile($org);
        $user = Viewer::user($request);
        $membership = $user ? OrganizationMember::where('organization_id', $org->id)->where('user_id', $user->id)->first() : null;

        return [
            'since' => $org->since ?: null,
            'partner_level' => $org->tr('partner_level') ?: null,
            'mission_html' => $profile['mission'] ?: null,
            'vision_html' => $profile['vision'] ?: null,
            'body_html' => $profile['body'] ?: null,
            'keywords' => $profile['keywords'],
            'cta' => $profile['ctaUrl'] ? ['label' => $profile['ctaLabel'], 'url' => $profile['ctaUrl']] : null,
            'socials' => array_map(fn ($s) => ['label' => $s['label'], 'url' => $s['url']], $profile['socials']),
            'email' => $org->email ?: null,
            'stats' => array_map(fn ($s) => ['key' => $s['icon'], 'value' => $s['value']], $profile['stats']),
            'highlights' => $profile['show']['about'] ? $profile['highlights'] : [],
            'achievements' => $profile['show']['achievements'] ? $profile['achievements'] : [],
            'projects' => $profile['show']['projects'] ? $profile['projects'] : [],
            'timeline' => $profile['show']['timeline'] ? $profile['timeline'] : [],
            'gallery' => $profile['show']['gallery'] ? $profile['gallery']->pluck('full')->values()->all() : [],
            'members' => $profile['show']['members'] ? $profile['members']->map(fn ($m) => [
                'user' => (new UserResource($m->user))->resolve($request),
                'role' => $m->role,
                'role_label' => Ecosystem::roleName($m->role),
                'routes' => $m->routes,
            ])->values()->all() : [],
            'connected' => $profile['show']['connected'] ? collect($profile['connected'])
                ->map(fn ($group) => ['label' => $group['label'], 'items' => collect($group['items'])->map(fn ($i) => collect($i)->only(['title', 'url', 'image', 'excerpt']))->values()->all()])
                ->filter(fn ($group) => $group['items'] !== [])->all() : (object) [],
            'volunteer' => [
                'title' => $org->tr('volunteer_title') ?: null,
                'text' => $org->tr('volunteer_text') ?: null,
                'button' => $org->tr('volunteer_button') ?: null,
                'url' => $profile['volunteerUrl'],
            ],
            'can_join' => Ecosystem::isPublic($org),
            /** The viewer's membership (only with a token): status pending | approved | rejected. */
            'membership' => $this->when($user !== null, fn () => $membership ? [
                'role' => $membership->role,
                'status' => $membership->status,
                'joined_at' => $membership->joined_at?->toAtomString(),
            ] : null),
        ];
    }
}
