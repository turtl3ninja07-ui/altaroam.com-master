<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\MyRouteResource;
use App\Models\Route;
use App\Models\User;
use App\Support\Dashboard\RouteForm;
use App\Support\Dashboard\RouteSubmissions;
use App\Support\Dashboard\Uploads;
use App\Support\Dashboard\WikilocImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Contributor Hub routes: the signed-in user's routes, drafts, review
 * submission, cover / gallery images, GPX and the Wikiloc importer.
 *
 * Workflow (same as the website dashboard): a new route is a `draft`; `submit`
 * sends it for review (`pending`, editors are emailed). Editing a pending or
 * published route as a contributor puts it back to `pending`; editors and
 * admins keep the status. `{route}` is the numeric route id; editors and
 * admins may open any route, contributors only their own (403 otherwise).
 *
 * The editable fields are those of the dashboard form (`fields` of GET
 * /me/routes/{route}). Gallery entries are `media:{id}` keys from the image
 * upload or URLs already on the route. Trail Passport fields (source,
 * trail_status, timeline, …) are only applied for editors/admins.
 *
 * @tags My routes
 */
class MyRouteController extends Controller
{
    /** My routes, latest change first; filter with `status`. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', 'in:all,draft,pending,published'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $status = $request->query('status', 'all');

        $routes = Route::where('user_id', $request->user()->id)
            ->whereIn('status', $status === 'all' ? RouteSubmissions::STATUSES : [$status])
            ->with('thumbnail')
            ->latest('updated_at')->latest('id')
            ->paginate(min((int) $request->integer('per_page', 20) ?: 20, 50));

        return MyRouteResource::collection($routes);
    }

    /**
     * Create a draft. Every field is optional (a title is needed to submit).
     * Multipart is accepted for `featured_image` and `gpx_file`.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(RouteForm::rules(true));
        $route = RouteSubmissions::createDraft($request->user(), Arr::except($data, ['featured_image', 'gpx_file', 'remove_featured']), $this->files($request));

        return MyRouteResource::full($route->refresh())->additional(['message' => __('app_community.route_draft_saved')])
            ->response()->setStatusCode(201);
    }

    /** One of my routes with all the editable fields. */
    public function show(Request $request, Route $route): MyRouteResource
    {
        $this->authorizeRoute($request->user(), $route);

        return MyRouteResource::full($route);
    }

    /**
     * Update a route; send only the fields to change. Drafts stay drafts; a
     * contributor's edit of a pending or published route sends it back to review.
     * For file uploads use multipart POST with `_method=PATCH`.
     */
    public function update(Request $request, Route $route): MyRouteResource
    {
        $user = $request->user();
        $this->authorizeRoute($user, $route);
        $data = $request->validate(RouteForm::rules(true));

        $this->save($route, $user, Arr::except($data, ['featured_image', 'gpx_file', 'remove_featured']), $this->files($request));
        $route->refresh();

        $message = match (true) {
            $route->status === 'draft' => __('app_community.route_draft_saved'),
            $user->canModerate() => __('dashboard.messages.route_saved'),
            default => __('dashboard.messages.route_resubmitted'),
        };

        return MyRouteResource::full($route)->additional(['message' => $message]);
    }

    /** Send a draft for review (status `pending`; editors are emailed). */
    public function submit(Request $request, Route $route): MyRouteResource
    {
        $this->authorizeRoute($request->user(), $route);
        if ($route->status !== 'draft') {
            throw ValidationException::withMessages(['status' => __('app_community.errors.only_drafts_submit')]);
        }
        if (blank($route->title) || $route->title === __('dashboard.routes.draft_title', [], 'el') || $route->title === __('dashboard.routes.draft_title', [], 'en')) {
            throw ValidationException::withMessages(['title' => __('app_community.errors.title_required')]);
        }

        RouteSubmissions::submit($route);

        return MyRouteResource::full($route->refresh())->additional(['message' => __('dashboard.messages.route_submitted')]);
    }

    /** Delete a draft (submitted and published routes cannot be deleted from the app). */
    public function destroy(Request $request, Route $route): JsonResponse
    {
        abort_unless($route->user_id === $request->user()->id, 403, __('dashboard.errors.not_allowed'));
        if ($route->status !== 'draft') {
            abort(409, __('app_community.errors.only_drafts'));
        }
        $route->delete();

        return response()->json(['message' => __('app_community.route_deleted')]);
    }

    /**
     * Upload an image to a route: `as=gallery` (default) appends it to the
     * gallery, `as=cover` makes it the cover photo.
     */
    public function uploadImage(Request $request, Route $route): MyRouteResource
    {
        $user = $request->user();
        $this->authorizeRoute($user, $route);
        $data = $request->validate([
            'image' => Uploads::imageRules(true),
            /** gallery | cover */
            'as' => ['nullable', 'in:gallery,cover'],
        ]);

        if (($data['as'] ?? 'gallery') === 'cover') {
            $this->save($route, $user, [], ['featured_image' => $request->file('image')]);
        } else {
            $gallery = RouteForm::formValues($route)['gallery'];
            if (count($gallery) >= RouteForm::MAX_GALLERY) {
                throw ValidationException::withMessages(['image' => __('app_community.errors.gallery_full', ['max' => RouteForm::MAX_GALLERY])]);
            }
            try {
                $media = Uploads::storeImage($request->file('image'), $user, $route, 'route-gallery');
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['image' => __('dashboard.errors.image_invalid')]);
            }
            $this->save($route, $user, ['gallery' => [...$gallery, "media:{$media->id}"]]);
        }

        return MyRouteResource::full($route->refresh())->additional(['message' => __('app_community.image_uploaded')]);
    }

    /**
     * Upload the route's GPX (≤ 5 MB). Distance, ascent, start and end are
     * recalculated from the track, like in the website dashboard.
     */
    public function uploadGpx(Request $request, Route $route): MyRouteResource
    {
        $user = $request->user();
        $this->authorizeRoute($user, $route);
        $request->validate(['gpx_file' => array_merge(['required'], array_diff(Uploads::gpxRules(), ['nullable']))]);

        $this->save($route, $user, [], ['gpx_file' => $request->file('gpx_file')]);

        return MyRouteResource::full($route->refresh())->additional(['message' => __('app_community.gpx_uploaded')]);
    }

    /**
     * Read a public Wikiloc trail page and return the values for a new route
     * (title, distance, elevation, difficulty, description…). Nothing is saved:
     * send the values to POST /me/routes.
     */
    public function importWikiloc(Request $request): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:1000']]);
        try {
            $result = WikilocImporter::import($data['url']);
        } catch (RuntimeException $e) {
            $code = in_array($e->getMessage(), ['invalid_url', 'fetch_failed', 'empty_or_blocked', 'description_not_found'], true) ? $e->getMessage() : 'fetch_failed';

            return response()->json(['message' => __("dashboard.wikiloc.errors.{$code}"), 'code' => $code, 'errors' => ['url' => [__("dashboard.wikiloc.errors.{$code}")]]], 422);
        }

        return response()->json(['data' => $result, 'message' => __('dashboard.wikiloc.success')]);
    }

    /**
     * Partial update. RouteForm resets the editor-only `source` to "community"
     * when it is missing (the dashboard form always sends it), so keep it.
     */
    private function save(Route $route, User $user, array $data, array $files = []): void
    {
        if ($user->canModerate() && ! array_key_exists('source', $data)) {
            $data['source'] = $route->source;
        }
        RouteSubmissions::update($route, $user, $data, $files, submit: false);
    }

    /** Uploaded files for RouteSubmissions::handleFiles(). */
    private function files(Request $request): array
    {
        return [
            'remove_featured' => $request->boolean('remove_featured'),
            'featured_image' => $request->file('featured_image'),
            'gpx_file' => $request->file('gpx_file'),
        ];
    }

    private function authorizeRoute(User $user, Route $route): void
    {
        abort_unless(RouteSubmissions::canEdit($user, $route), 403, __('dashboard.errors.not_allowed'));
    }
}
