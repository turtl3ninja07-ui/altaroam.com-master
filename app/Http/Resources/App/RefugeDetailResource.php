<?php

namespace App\Http\Resources\App;

use App\Models\HazardAlert;
use App\Models\Refuge;
use App\Support\Community\Img;
use App\Support\Seo\PublicContent;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Everything on the refuge page: texts, facts, public contact line, manager
 * organisation, active hazard alerts, local partners, the availability
 * calendar for the coming months and other refuges in the region.
 *
 * @mixin Refuge
 */
class RefugeDetailResource extends RefugeResource
{
    /**
     * @param  Collection<int, HazardAlert>  $alerts
     * @param  array{from: string, to: string, ranges: list<array>, days: list<array>}  $availability
     */
    public function __construct(Refuge $refuge, private Collection $alerts, private Collection $partners, private array $availability, private Collection $others)
    {
        parent::__construct($refuge);
    }

    public function toArray(Request $request): array
    {
        $org = $this->managerOrganization;
        $orgPublic = $org && $org->status === 'published' && PublicContent::isPublic($org);

        return parent::toArray($request) + [
            /** Body as HTML. */
            'body_html' => $this->tr('body') ?: null,
            'summary' => $this->tr('seo_description') ?: null,
            /** The public contact line (usually phone numbers) as shown on the page. */
            'contact_info' => $this->tr('contact_info') ?: null,
            'phones' => $this->phones((string) $this->tr('contact_info')),
            'manager_organization' => $org && $org->status === 'published' ? [
                'id' => (int) $org->id,
                'slug' => (string) $org->slug,
                'title' => (string) $org->tr('title'),
                'logo_url' => Img::media($org->logo, 'medium'),
                'url' => $orgPublic ? lroute('ecosystem.show', $org) : null,
            ] : null,
            'hazard_alerts' => $this->alerts->map(fn (HazardAlert $a) => [
                'id' => (int) $a->id,
                'type' => (string) $a->type,
                'severity' => (string) $a->severity,
                'title' => (string) $a->tr('title'),
                'valid_until' => $a->valid_until?->toAtomString(),
            ])->values()->all(),
            'local_partners' => PartnerResource::collection($this->partners)->resolve($request),
            'availability' => $this->availability,
            'other_refuges' => $this->others->map(fn (Refuge $r) => [
                'id' => (int) $r->id,
                'slug' => (string) $r->slug,
                'title' => (string) $r->tr('title'),
                'elevation_text' => $r->elevation_raw ?: null,
            ])->values()->all(),
        ];
    }

    /** tel: numbers found in the contact line. */
    private function phones(string $text): array
    {
        preg_match_all('/\+?\d[\d\- ]{6,}\d/u', $text, $m);

        return array_values(array_unique(array_map(fn ($p) => preg_replace('/[^\d+]/', '', $p), $m[0])));
    }
}
