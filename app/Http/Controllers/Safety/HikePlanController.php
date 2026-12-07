<?php

namespace App\Http\Controllers\Safety;

use App\Http\Controllers\Controller;
use App\Models\HikePlan;
use App\Models\Route;
use App\Support\Safety\HikePlans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Share my hike": anyone (logged in or not) creates a plan from a route page and
 * gets two links — a public share link for family/friends (/hike/{token}) and a
 * secret manage link to mark "I'm back safe" or extend the return time.
 * Nothing is sent to third parties: sharing happens through the user's own apps.
 */
class HikePlanController extends Controller
{
    /** Allowed "extend" steps in minutes. */
    public const EXTEND_STEPS = HikePlans::EXTEND_STEPS;

    public function store(Request $request, Route $trail): RedirectResponse
    {
        abort_unless($trail->status === 'published', 404);
        $locale = in_array($request->input('locale'), ['el', 'en'], true) ? $request->input('locale') : config('app.default_locale', 'el');
        app()->setLocale($locale);

        $data = $request->validateWithBag('hike', HikePlans::rules(), [], __('safety.hike.attributes'));

        [$start, $return] = HikePlans::times($data);
        if ($errors = HikePlans::timeErrors($start, $return)) {
            return back()->withErrors($errors, 'hike')->withInput()->withFragment('share-hike');
        }

        [$plan, $secret] = HikePlans::create($trail, $data, $start, $return, $request->user()?->id, $locale);

        return redirect()->to($plan->manageUrl($secret))->with('hike_created', true);
    }

    public function show(HikePlan $plan): Response
    {
        return $this->page($plan, null);
    }

    public function manage(HikePlan $plan, string $secret): Response
    {
        abort_unless($plan->checkSecret($secret), 404);

        return $this->page($plan, $secret);
    }

    public function finish(HikePlan $plan, string $secret): RedirectResponse
    {
        abort_unless($plan->checkSecret($secret), 404);
        HikePlans::finish($plan);

        return redirect()->to($plan->manageUrl($secret))->with('hike_status', 'finished');
    }

    public function extend(Request $request, HikePlan $plan, string $secret): RedirectResponse
    {
        abort_unless($plan->checkSecret($secret), 404);
        $minutes = (int) $request->validate(['minutes' => ['required', 'integer', 'in:'.implode(',', self::EXTEND_STEPS)]])['minutes'];
        HikePlans::extend($plan, $minutes);

        return redirect()->to($plan->manageUrl($secret))->with('hike_status', 'extended');
    }

    private function page(HikePlan $plan, ?string $secret): Response
    {
        $plan->load(['route' => fn ($q) => $q->withTrashed()->with(['translations', 'gpx'])]);

        return response()
            ->view('safety.hike.show', [
                'plan' => $plan,
                'trail' => $plan->route,
                'secret' => $secret,
                'extendSteps' => self::EXTEND_STEPS,
            ])
            // Private, short-lived pages: never indexed, cached or leaked through the Referer header
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
