<?php

namespace App\Http\Controllers;

use App\Models\LocalPartner;
use App\Models\RouteRegion;
use App\Support\Partners\Partners;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * /partners — local partners directory (category / region filters, sponsored
 * first), "Become a partner" inquiry form and the outbound click counter.
 * Shared logic: App\Support\Partners\Partners.
 */
class PartnerController extends Controller
{
    public function index(Request $request): View
    {
        $category = in_array($request->query('category'), LocalPartner::CATEGORIES, true) ? $request->query('category') : '';
        $regions = RouteRegion::with('translations')->orderBy('sort')->orderBy('name')->get();
        $regionSlug = (string) $request->query('region', '');
        $region = $regionSlug !== '' ? $regions->firstWhere('slug', $regionSlug) : null;

        $partners = Partners::directory($category, $region, $regionSlug)
            ->displayOrder()
            ->paginate(24)->withQueryString();

        return view('partners.index', compact('partners', 'regions', 'region', 'regionSlug', 'category'));
    }

    public function become(): View
    {
        return view('partners.become');
    }

    public function inquire(Request $request): RedirectResponse
    {
        $back = redirect()->to(lroute('partners.become').'#partner-form');

        if (filled($request->input('website_url'))) {
            return $back->with('inquiry', 'sent');
        }

        $validator = Validator::make($request->all(), Partners::inquiryRules(), [], Partners::inquiryAttributes());
        if ($validator->fails()) {
            return $back->withErrors($validator, 'inquiry')->withInput();
        }

        Partners::inquire($validator->validated(), $request->ip());

        return $back->with('inquiry', 'sent');
    }

    /** Website link: counts the click and redirects to the partner's site. */
    public function visit(Request $request, LocalPartner $partner): RedirectResponse
    {
        abort_unless($partner->status === 'published', 404);
        $url = $partner->targetUrl('website') ?? abort(404);

        if (! Partners::isBot($request->userAgent())) {
            LocalPartner::recordClick($partner, 'website');
        }

        return redirect()->away($url);
    }

    /** Phone / email links open directly (tel:, mailto:); the page reports the click with a beacon. */
    public function click(Request $request, LocalPartner $partner, string $target): Response
    {
        abort_unless($partner->status === 'published' && in_array($target, ['phone', 'email'], true) && $partner->targetUrl($target), 404);

        if (! Partners::isBot($request->userAgent())) {
            LocalPartner::recordClick($partner, $target);
        }

        return response()->noContent();
    }
}
