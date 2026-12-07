<?php

namespace App\Http\Controllers\App\Places;

use App\Http\Controllers\App\Places\Concerns\PlacesHelpers;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\PartnerResource;
use App\Models\LocalPartner;
use App\Models\RouteRegion;
use App\Support\Discovery\GeoQuery;
use App\Support\Partners\Partners;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Local partners directory (guides, outfitters, guesthouses, taverns,
 * transport), outbound click counting and "Become a partner" inquiries.
 *
 * @tags Partners
 */
class PartnerController extends Controller
{
    use PlacesHelpers;

    /**
     * List local partners.
     *
     * Active sponsorships first, then featured, manual order and name (with `near`:
     * sponsored first, then nearest).
     *
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** guide | outfitter | guesthouse | tavern | transport | other */
            'category' => ['nullable', Rule::in(LocalPartner::CATEGORIES)],
            /** Route region slug or id. */
            'region' => ['nullable', 'string', 'max:200'],
            ...$this->nearRules(),
            ...$this->pagingRules(),
        ]);

        $regionKey = (string) $request->query('region', '');
        $region = $regionKey !== '' ? RouteRegion::where(ctype_digit($regionKey) ? 'id' : 'slug', $regionKey)->first() : null;
        $query = Partners::directory((string) $request->query('category', ''), $region, $regionKey);

        if ($near = $this->near($request)) {
            GeoQuery::within($query->sponsoredFirst(), 'local_partners.latitude', 'local_partners.longitude', ...$near);
        } else {
            $query->displayOrder();
        }

        return PartnerResource::collection($query->paginate($this->perPage($request))->withQueryString());
    }

    /**
     * Local partner detail.
     *
     * By id or slug.
     *
     * @unauthenticated
     */
    public function show(string $partner): PartnerResource
    {
        return new PartnerResource($this->partner($partner)->load(['translations', 'logo', 'routeRegions.translations', 'refugeRegions.translations']));
    }

    /**
     * Count a tap on a partner's website, phone or email.
     *
     * Counted like the site's links (crawlers are ignored). Returns the URL to open
     * (https:, tel: or mailto:); 404 when the partner has no such contact.
     *
     * @unauthenticated
     */
    public function click(Request $request, string $partner): JsonResponse
    {
        $data = $request->validate([
            /** website | phone | email */
            'kind' => ['required', Rule::in(LocalPartner::CLICK_TARGETS)],
        ]);
        $partner = $this->partner($partner);
        $url = $partner->targetUrl($data['kind']) ?? abort(404);

        if (! Partners::isBot($request->userAgent())) {
            LocalPartner::recordClick($partner, $data['kind']);
        }

        return response()->json(['data' => ['kind' => $data['kind'], 'url' => $url]]);
    }

    /**
     * Become a partner.
     *
     * A business asks to be listed; stored and emailed to the AltaRoam team.
     *
     * @unauthenticated
     */
    public function inquire(Request $request): JsonResponse
    {
        // Honeypot (as on the site form)
        if (filled($request->input('website_url'))) {
            return response()->json(['message' => __('app_places.inquiry_sent')], 202);
        }

        $inquiry = Partners::inquire($request->validate(Partners::inquiryRules(), [], Partners::inquiryAttributes()), $request->ip());

        return response()->json(['data' => ['id' => (int) $inquiry->id], 'message' => __('app_places.inquiry_sent')], 201);
    }

    private function partner(string $key): LocalPartner
    {
        return $this->findByKey(LocalPartner::query()->published(), $key);
    }
}
