<?php

namespace App\Support\Dashboard;

use App\Models\Route;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Contributor route workflow shared by the Contributor Hub (Dashboard\RouteController)
 * and the app API (App\Community\MyRouteController). Spec 04 §A.8:
 * draft → submit → pending; a contributor's edit of any non-draft route (even a
 * published one) puts it back to pending; moderators (editors/admins) can edit
 * any route and keep its status. The pending transition triggers
 * RouteSubmissionObserver (editor + author emails).
 */
class RouteSubmissions
{
    public const STATUSES = ['published', 'pending', 'draft'];

    public static function canEdit(User $user, Route $route): bool
    {
        return $route->user_id === $user->id || $user->canModerate();
    }

    /**
     * Submit a new route for review (dashboard form). Reuses the user's own
     * autosaved draft/pending route when $reuseId points to one.
     *
     * @param  array  $data  validated RouteForm::rules() input
     */
    public static function submitNew(User $user, array $data, ?int $reuseId = null, array $files = []): Route
    {
        return DB::transaction(function () use ($user, $data, $reuseId, $files) {
            $route = null;
            if ($reuseId) {
                $candidate = Route::find($reuseId);
                $route = $candidate && $candidate->user_id === $user->id && in_array($candidate->status, ['draft', 'pending'], true) ? $candidate : null;
            }
            $route ??= new Route(['user_id' => $user->id, 'source' => 'community']);
            $route->user_id ??= $user->id;
            $route->title = trim(strip_tags($data['title']));
            $route->slug = Greeklish::uniqueRouteSlug($route->title, $route->id);
            $route->status = 'pending';
            $route->is_autosave_draft = false;
            RouteForm::apply($route, $data, $user);
            self::handleFiles($route, $user, $files);

            return $route;
        });
    }

    /**
     * A new explicit draft (app API). Not an autosave draft, so it shows up in
     * the dashboard like any other draft.
     *
     * @param  array  $data  validated RouteForm::rules(true) input
     */
    public static function createDraft(User $user, array $data, array $files = []): Route
    {
        return DB::transaction(function () use ($user, $data, $files) {
            $title = filled($data['title'] ?? null) ? trim(strip_tags($data['title'])) : __('dashboard.routes.draft_title');
            $route = new Route([
                'user_id' => $user->id, 'title' => $title, 'slug' => Greeklish::uniqueRouteSlug($title),
                'status' => 'draft', 'is_autosave_draft' => false, 'source' => 'community',
            ]);
            RouteForm::apply($route, $data, $user);
            self::handleFiles($route, $user, $files);

            return $route;
        });
    }

    /**
     * Save an edit (dashboard form / app API). A contributor's edit of a pending
     * or published route sends it back to pending; drafts stay drafts unless
     * $submit (the dashboard form always submits).
     *
     * @param  array  $data  validated RouteForm::rules() input (partial keys allowed)
     */
    public static function update(Route $route, User $user, array $data, array $files = [], bool $submit = true): Route
    {
        DB::transaction(function () use ($route, $user, $data, $files, $submit) {
            if (filled($data['title'] ?? null)) {
                $title = trim(strip_tags($data['title']));
                // Slugs stay stable once a route has been published (the legacy regenerated them on every save)
                if ($title !== $route->title && ! $route->published_at) {
                    $route->slug = Greeklish::uniqueRouteSlug($title, $route->id);
                }
            }
            if (! $user->canModerate() && ($submit || $route->status !== 'draft')) {
                $route->status = 'pending';
            }
            $route->is_autosave_draft = false;
            $meta = (array) $route->meta;
            unset($meta['dashboard_autosave']);
            $route->meta = $meta ?: null;
            RouteForm::apply($route, $data, $user);
            self::handleFiles($route, $user, $files);
        });

        return $route;
    }

    /** A draft goes to review (status pending → editor emails). */
    public static function submit(Route $route): Route
    {
        $route->is_autosave_draft = false;
        $route->status = 'pending';
        $route->save();

        return $route;
    }

    /**
     * Cover image, removal of the cover and GPX (the GPX overwrites distance,
     * elevation, start and end like the legacy dashboard).
     *
     * @param  array{featured_image?: ?UploadedFile, remove_featured?: bool, gpx_file?: ?UploadedFile}  $files
     */
    public static function handleFiles(Route $route, User $user, array $files): void
    {
        if (! empty($files['remove_featured'])) {
            $route->forceFill(['thumbnail_media_id' => null])->save();
        }
        $image = $files['featured_image'] ?? null;
        if ($image instanceof UploadedFile) {
            try {
                $media = Uploads::storeImage($image, $user, $route, 'route-cover');
            } catch (RuntimeException) {
                throw ValidationException::withMessages(['featured_image' => __('dashboard.errors.image_invalid')]);
            }
            $route->forceFill(['thumbnail_media_id' => $media->id])->save();
            $route->unsetRelation('thumbnail');
        }

        $gpx = $files['gpx_file'] ?? null;
        if ($gpx instanceof UploadedFile) {
            $stats = Uploads::storeGpx($gpx, $route);
            if ($stats === null) {
                throw ValidationException::withMessages(['gpx_file' => __('dashboard.errors.gpx_invalid')]);
            }
            RouteForm::applyGpxStats($route, $stats);
        }
    }
}
