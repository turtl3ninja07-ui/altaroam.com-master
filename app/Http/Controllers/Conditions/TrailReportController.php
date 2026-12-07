<?php

namespace App\Http\Controllers\Conditions;

use App\Http\Controllers\Controller;
use App\Models\Route;
use App\Support\Community\TrailReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /routes/{trail:slug}/reports — web version of the PWA trail report
 * (FieldController::createReport). Stored as moderation_status=pending so it
 * lands in the existing admin moderation queue (admin.trail-reports.*).
 * Rules and storage: App\Support\Community\TrailReports (shared with the app API).
 */
class TrailReportController extends Controller
{
    public const TRAIL_RATINGS = TrailReports::TRAIL_RATINGS;

    public const MARKING_RATINGS = TrailReports::MARKING_RATINGS;

    public const WATER = TrailReports::WATER;

    public const MAX_PER_HOUR = TrailReports::MAX_PER_HOUR;

    public function store(Request $request, Route $trail): RedirectResponse
    {
        abort_unless($trail->status === 'published', 404);
        $locale = in_array($request->input('locale'), ['el', 'en'], true) ? $request->input('locale') : config('app.default_locale', 'el');
        app()->setLocale($locale);
        $back = lroute('routes.show', $trail, $locale).'#reports';
        $user = $request->user();

        // Only stored reports count towards the limit (a failed validation does not)
        if ($minutes = TrailReports::throttledFor($user)) {
            return redirect()->to($back)->withInput()->withErrors(['report' => __('reports.errors.throttled', [
                'minutes' => $minutes,
            ])], 'report');
        }

        $validator = TrailReports::validator($request->all());
        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator, 'report')->withInput();
        }

        try {
            TrailReports::store($user, $trail, $validator->validated(), $request->file('photo'));
        } catch (ValidationException $e) {
            throw $e->errorBag('report');
        }

        return redirect()->to($back)->with('report_status', __('reports.submitted'));
    }
}
