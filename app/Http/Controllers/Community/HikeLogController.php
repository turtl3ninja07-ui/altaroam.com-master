<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\HikeLog;
use App\Models\Route;
use App\Support\Community\HikeLogs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Hike logs from the route page: POST /routes/{trail}/hikes (log a hike with
 * report, conditions, up to 6 photos, optional rating/difficulty vote) and
 * POST /hikes/{log}/report (flag a public log → hidden until reviewed in
 * /admin/hike-logs). Editing and deleting live in the dashboard
 * (Dashboard\HikeLogController).
 */
class HikeLogController extends Controller
{
    public const MAX_PER_HOUR = HikeLogs::MAX_PER_HOUR;

    public const REPORT_MAX = HikeLogs::REPORT_MAX;

    public function store(Request $request, Route $trail): RedirectResponse
    {
        abort_unless($trail->status === 'published', 404);
        $locale = self::locale($request);
        $back = lroute('routes.show', $trail, $locale).'#hikes';
        $user = $request->user();

        if ($minutes = HikeLogs::throttledFor($user)) {
            return redirect()->to($back)->withInput()->withErrors(['hike' => __('community.errors.throttled', [
                'minutes' => $minutes,
            ])], 'hike');
        }

        $validator = validator($request->all(), self::rules(), [], __('community.attributes'));
        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator, 'hike')->withInput($request->except('photos'));
        }

        try {
            HikeLogs::create($user, $trail, $validator->validated(), $request->file('photos', []), $request->boolean('is_public'));
        } catch (ValidationException $e) {
            throw $e->errorBag('hike');
        }

        return redirect()->to($back)->with('hike_status', __('community.hikes.saved'));
    }

    public function report(Request $request, HikeLog $log): RedirectResponse
    {
        $locale = self::locale($request);
        $route = $log->route;
        abort_unless($route && $route->status === 'published' && $log->isVisible(), 404);
        $back = lroute('routes.show', $route, $locale).'#hikes';
        $user = $request->user();

        if ($log->user_id === $user->id) {
            return redirect()->to($back);
        }
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        HikeLogs::report($log, $user, $data['reason'] ?? null);

        return redirect()->to($back)->with('hike_status', __('community.hikes.reported'));
    }

    /** Validation rules shared with the dashboard edit form (HikeLogs::rules()). */
    public static function rules(bool $photosRequired = false): array
    {
        return HikeLogs::rules();
    }

    public static function locale(Request $request): string
    {
        $locale = in_array($request->input('locale'), ['el', 'en'], true) ? $request->input('locale') : config('app.default_locale', 'el');
        app()->setLocale($locale);

        return $locale;
    }
}
