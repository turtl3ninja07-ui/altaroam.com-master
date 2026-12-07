<?php

namespace App\Http\Controllers\App\Safety;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\HikePlanResource;
use App\Models\HikePlan;
use App\Support\AppApi\Lookup;
use App\Support\AppApi\Viewer;
use App\Support\Safety\HikePlans;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * "Share my hike": a plan with start and expected return times that the hiker shares
 * with family or friends (share link). The creator manages it with the secret returned
 * once on creation (send it as `secret` in the body or as the `X-Hike-Secret` header).
 * Nothing is sent to third parties; plans are deleted 30 days after creation.
 *
 * @tags Safety
 */
class HikePlanController extends Controller
{
    /**
     * Create a plan for a published route. Works without an account; with a token the
     * plan is also listed under /me/hike-plans. Times are Greek local time (Y-m-d\TH:i).
     *
     * @unauthenticated
     */
    public function store(Request $request, string $route): JsonResponse
    {
        $trail = Lookup::publishedRoute($route);
        $data = $request->validate(HikePlans::rules(), [], __('safety.hike.attributes'));

        [$start, $return] = HikePlans::times($data);
        if ($errors = HikePlans::timeErrors($start, $return)) {
            throw ValidationException::withMessages($errors);
        }

        [$plan, $secret] = HikePlans::create($trail, $data, $start, $return, Viewer::user($request)?->id, app()->getLocale());
        $plan->load(['route.translations']);

        return HikePlanResource::created($plan, $secret)->response()->setStatusCode(201);
    }

    /**
     * A plan as the people it is shared with see it, including whether the group is overdue.
     *
     * @unauthenticated
     */
    public function show(string $plan): JsonResponse
    {
        return $this->private(new HikePlanResource($this->find($plan)));
    }

    /**
     * "I'm back safe": marks the plan finished (needs the manage secret).
     *
     * @unauthenticated
     */
    public function finish(Request $request, string $plan): JsonResponse
    {
        /** The manage secret (or send the X-Hike-Secret header). */
        $request->validate(['secret' => ['nullable', 'string', 'max:100']]);
        $model = $this->managed($request, $plan);
        HikePlans::finish($model);

        return $this->private(new HikePlanResource($model));
    }

    /**
     * Extend the expected return time by 30, 60, 120 or 240 minutes (needs the manage
     * secret). An overdue plan is extended from now; a finished plan is reopened.
     *
     * @unauthenticated
     */
    public function extend(Request $request, string $plan): JsonResponse
    {
        $minutes = (int) $request->validate([
            'minutes' => ['required', 'integer', 'in:'.implode(',', HikePlans::EXTEND_STEPS)],
            /** The manage secret (or send the X-Hike-Secret header). */
            'secret' => ['nullable', 'string', 'max:100'],
        ])['minutes'];
        $model = $this->managed($request, $plan);
        HikePlans::extend($model, $minutes);

        return $this->private(new HikePlanResource($model));
    }

    /** My hike plans (created with my token), newest first. */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return HikePlanResource::collection(
            HikePlan::where('user_id', $request->user()->id)
                ->with(['route' => fn ($q) => $q->withTrashed()->with('translations')])
                ->latest('starts_at')->latest('id')
                ->paginate(Lookup::perPage($request))->withQueryString()
        );
    }

    private function find(string $token): HikePlan
    {
        return HikePlan::where('token', $token)
            ->with(['route' => fn ($q) => $q->withTrashed()->with('translations')])
            ->firstOrFail();
    }

    private function managed(Request $request, string $token): HikePlan
    {
        $plan = $this->find($token);
        $secret = (string) ($request->input('secret') ?? $request->header('X-Hike-Secret', ''));
        abort_unless($secret !== '' && $plan->checkSecret($secret), 404);

        return $plan;
    }

    /** Private, short-lived data: never cached by shared caches. */
    private function private(HikePlanResource $resource): JsonResponse
    {
        return $resource->response()->header('Cache-Control', 'private, no-store');
    }
}
