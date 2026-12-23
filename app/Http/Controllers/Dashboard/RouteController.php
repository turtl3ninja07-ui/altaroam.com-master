<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Route;
use App\Models\User;
use App\Support\Dashboard\Greeklish;
use App\Support\Dashboard\RouteForm;
use App\Support\Dashboard\RouteSubmissions;
use App\Support\Dashboard\Uploads;
use App\Support\Dashboard\WikilocImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Contributor Hub route CRUD (legacy ar_submit_route / ar_update_route,
 * altaroam_route_autosave and the Wikiloc importer).
 *
 * Approval workflow (spec 04 §A.8): autosave → draft; submit → pending;
 * a contributor's edit of any route (even published) puts it back to pending.
 * Moderators (editors/admins) can edit any route and keep its status.
 */
class RouteController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = in_array($request->query('status'), ['published', 'pending', 'draft'], true) ? $request->query('status') : 'all';
        $routes = Route::where('user_id', $user->id)
            ->whereIn('status', $status === 'all' ? ['published', 'pending', 'draft'] : [$status])
            ->latest('updated_at')
            ->get(['id', 'title', 'slug', 'status', 'primary_activity', 'updated_at']);

        return view('dashboard.routes.index', [
            'user' => $user,
            'routes' => $routes,
            'status' => $status,
            'search' => (string) $request->query('search', ''),
            'counts' => DashboardController::counts($user),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Route $trail): View
    {
        $this->authorizeRoute($request->user(), $trail);

        return $this->form($request, $trail);
    }

    private function form(Request $request, ?Route $route): View
    {
        $user = $request->user();
        $values = RouteForm::formValues($route);
        $restored = false;

        // Autosaved edits of a published route are kept aside (meta) until submitted
        $autosave = $route?->meta['dashboard_autosave'] ?? null;
        if ($route && is_array($autosave) && isset($autosave['payload'], $autosave['at']) && $autosave['at'] >= $route->updated_at->timestamp) {
            $values = array_replace($values, Arr::except($autosave['payload'], ['gallery_preview']));
            $restored = true;
        }

        return view('dashboard.routes.form', [
            'user' => $user,
            'route' => $route,
            'values' => $values,
            'galleryPreview' => $this->galleryPreview((array) ($values['gallery'] ?? []), $values['gallery_preview'] ?? []),
            'restored' => $restored,
            'canModerate' => $user->canModerate(),
            'organizations' => RouteForm::organizations(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(RouteForm::rules() + ['autosave_route_id' => ['nullable', 'integer']]);

        $route = RouteSubmissions::submitNew($user, $data, ! empty($data['autosave_route_id']) ? (int) $data['autosave_route_id'] : null, $this->files($request));

        return redirect()->route('dashboard.routes.edit', $route->id)->with('status', __('dashboard.messages.route_submitted'));
    }

    public function update(Request $request, Route $trail): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeRoute($user, $trail);
        $data = $request->validate(RouteForm::rules());

        RouteSubmissions::update($trail, $user, $data, $this->files($request));

        return redirect()->route('dashboard.routes.edit', $trail->id)->with('status', __(
            $user->canModerate() ? 'dashboard.messages.route_saved' : 'dashboard.messages.route_resubmitted'
        ));
    }

    /** JSON autosave (debounced from the form). Never touches files or the route status. */
    public function autosave(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(Arr::except(RouteForm::rules(true), ['featured_image', 'gpx_file', 'remove_featured'])
            + ['route_id' => ['nullable', 'integer']]);
        $data = Arr::except($data, ['featured_image', 'gpx_file', 'remove_featured']);

        $route = null;
        if (! empty($data['route_id'])) {
            $route = Route::find((int) $data['route_id']);
            if (! $route) {
                return response()->json(['ok' => false, 'message' => 'invalid_route'], 404);
            }
            if (! $this->canEdit($user, $route)) {
                return response()->json(['ok' => false, 'message' => 'not_allowed'], 403);
            }
        }
        unset($data['route_id']);

        if ($route && $route->status === 'published') {
            // Keep the live record untouched: park the edit until it is submitted
            $meta = (array) $route->meta;
            $meta['dashboard_autosave'] = ['payload' => $data, 'at' => now()->timestamp, 'by' => $user->id];
            $route->meta = $meta;
            $route->timestamps = false;
            $route->save();
        } else {
            DB::transaction(function () use (&$route, $user, $data) {
                if (! $route) {
                    $title = filled($data['title'] ?? null) ? trim(strip_tags($data['title'])) : __('dashboard.routes.draft_title');
                    $route = new Route([
                        'user_id' => $user->id, 'title' => $title, 'slug' => Greeklish::uniqueRouteSlug($title),
                        'status' => 'draft', 'is_autosave_draft' => true, 'source' => 'community',
                    ]);
                } elseif (filled($data['title'] ?? null) && ! $route->published_at && trim(strip_tags($data['title'])) !== $route->title) {
                    $route->slug = Greeklish::uniqueRouteSlug(trim(strip_tags($data['title'])), $route->id);
                }
                $route->autosaved_at = now();
                RouteForm::apply($route, $data, $user);
            });
        }

        return response()->json(['ok' => true, 'route_id' => $route->id, 'time' => now()->format('H:i')]);
    }

    /** Gallery image upload (replaces the legacy unsigned Cloudinary widget). */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => Uploads::imageRules(true)]);
        try {
            $media = Uploads::storeImage($request->file('image'), $request->user(), null, 'route-gallery');
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['image' => __('dashboard.errors.image_invalid')]);
        }

        return response()->json(['ok' => true, 'id' => $media->id, 'key' => "media:{$media->id}", 'url' => upload_url($media->path)]);
    }

    /** GPX of one multi-day stage; the form puts the returned URL in the stage's gpx_url. */
    public function uploadStageGpx(Request $request): JsonResponse
    {
        $request->validate(['gpx' => array_merge(['required'], array_diff(Uploads::gpxRules(), ['nullable']))]);
        $stored = Uploads::storeStageGpx($request->file('gpx'));
        if ($stored === null) {
            throw ValidationException::withMessages(['gpx' => __('dashboard.errors.gpx_invalid')]);
        }

        return response()->json([
            'ok' => true,
            'url' => route('gpx.stage', $stored['token']),
            'distance_km' => $stored['stats']['distance_km'],
        ]);
    }

    public function wikiloc(Request $request): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:1000']]);
        try {
            $result = WikilocImporter::import($data['url']);
        } catch (RuntimeException $e) {
            $code = in_array($e->getMessage(), ['invalid_url', 'fetch_failed', 'empty_or_blocked', 'description_not_found'], true) ? $e->getMessage() : 'fetch_failed';

            return response()->json(['ok' => false, 'code' => $code, 'message' => __("dashboard.wikiloc.errors.{$code}")], 422);
        }

        return response()->json(['ok' => true, 'data' => $result, 'message' => __('dashboard.wikiloc.success')]);
    }

    /** Uploaded files of the form for RouteSubmissions::handleFiles(). */
    private function files(Request $request): array
    {
        return [
            'remove_featured' => $request->boolean('remove_featured'),
            'featured_image' => $request->file('featured_image'),
            'gpx_file' => $request->file('gpx_file'),
        ];
    }

    /** Preview URLs for the gallery keys ("media:ID" or URL). */
    private function galleryPreview(array $items, array $known): array
    {
        $ids = collect($items)->map(fn ($i) => preg_match('/^media:(\d+)$/', (string) $i, $m) ? (int) $m[1] : null)->filter()->all();
        $media = $ids ? Media::whereIn('id', $ids)->get()->keyBy('id') : collect();

        return collect($items)->mapWithKeys(function ($item) use ($known, $media) {
            $item = (string) $item;
            if (isset($known[$item])) {
                return [$item => $known[$item]];
            }
            if (preg_match('/^media:(\d+)$/', $item, $m)) {
                return [$item => ($row = $media->get((int) $m[1])) ? upload_url($row->path) : null];
            }

            return [$item => $item];
        })->filter()->all();
    }

    private function canEdit(User $user, Route $route): bool
    {
        return RouteSubmissions::canEdit($user, $route);
    }

    private function authorizeRoute(User $user, Route $route): void
    {
        abort_unless($this->canEdit($user, $route), 403, __('dashboard.errors.not_allowed'));
    }
}
