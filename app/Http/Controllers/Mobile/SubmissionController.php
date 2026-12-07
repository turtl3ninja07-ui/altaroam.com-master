<?php

namespace App\Http\Controllers\Mobile;

use App\Legacy\Parse;
use App\Mobile\GpxValidator;
use App\Mobile\MobileAuth;
use App\Mobile\MobileError;
use App\Mobile\Payloads\RoutePayload;
use App\Mobile\RateLimit;
use App\Mobile\Text;
use App\Models\Media;
use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** POST /routes/create and GET /routes/mine */
class SubmissionController extends MobileController
{
    private const SHORT_FIELDS = [
        'location' => 160, 'distance' => 50, 'duration' => 50, 'elevation' => 50, 'difficulty' => 30,
        'season' => 100, 'start_point' => 300, 'end_point' => 300, 'route_type' => 100, 'suitable_for' => 250,
    ];

    private const STATUS_LABELS = [
        'publish' => 'Δημοσιευμένη', 'pending' => 'Σε αναμονή ελέγχου', 'draft' => 'Πρόχειρη',
        'future' => 'Προγραμματισμένη', 'private' => 'Ιδιωτική',
    ];

    /** WP edit_posts: contributors and up. */
    private function canSubmit(User $user): bool
    {
        return in_array($user->role, ['admin', 'editor', 'contributor'], true);
    }

    public function create(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $gpx = $request->file('gpx_file');
        $gpx = $gpx instanceof UploadedFile ? $gpx : null;

        // altaroam-gpx-storage ran first (rest_request_before_callbacks) whenever a GPX was attached
        if ($gpx) {
            $storageError = fn (int $status) => new MobileError('altaroam_gpx_storage_failed',
                'GPX storage failed. No new GPX reference was saved; any previous GPX was retained. Non-GPX route changes may have been saved.', $status);
            if (! $this->canSubmit($user)) {
                throw $storageError(403);
            }
            if (! GpxValidator::validFile($gpx)) {
                throw $storageError(400);
            }
        }

        if (! $this->canSubmit($user)) {
            throw new MobileError('altaroam_route_forbidden', 'Ο λογαριασμός σου δεν έχει δικαίωμα υποβολής διαδρομής.', 403);
        }
        $rateKey = 'route_submit_'.$user->id;
        if (RateLimit::count($rateKey) >= 5) {
            throw new MobileError('altaroam_route_rate_limited', 'Έχεις κάνει πολλές υποβολές. Δοκίμασε ξανά σε μία ώρα.', 429);
        }

        $title = Text::sanitizeText($this->param($request, 'title'));
        $location = Text::sanitizeText($this->param($request, 'location'));
        $difficulty = Text::sanitizeText($this->param($request, 'difficulty'));
        $overview = Text::sanitizeTextarea($this->param($request, 'overview'));
        $description = Text::sanitizeTextarea($this->param($request, 'route_description'));
        if ($title === '' || $location === '' || $difficulty === '' || $overview === '' || $description === '') {
            throw new MobileError('altaroam_route_missing', 'Συμπλήρωσε όλα τα απαραίτητα πεδία.', 400);
        }
        if (Text::length($title) > 160 || Text::length($location) > 160 || Text::length($overview) > 900 || Text::length($description) > 20000) {
            throw new MobileError('altaroam_route_too_long', 'Κάποιο πεδίο είναι μεγαλύτερο από το επιτρεπτό όριο.', 400);
        }
        if (! in_array($difficulty, ['Εύκολη', 'Μέτρια', 'Δύσκολη'], true)) {
            throw new MobileError('altaroam_route_difficulty', 'Επίλεξε έγκυρη δυσκολία.', 400);
        }

        $mapUrl = trim((string) (is_scalar($v = $this->param($request, 'embed_map')) ? $v : ''));
        if ($mapUrl !== '') {
            $scheme = strtolower((string) parse_url($mapUrl, PHP_URL_SCHEME));
            if (! in_array($scheme, ['http', 'https'], true) || Text::length($mapUrl) > 1000) {
                throw new MobileError('altaroam_route_map', 'Ο σύνδεσμος χάρτη δεν είναι έγκυρος.', 400);
            }
            $mapUrl = Text::escUrl($mapUrl);
        }

        $cover = $request->file('cover_image');
        $cover = $cover instanceof UploadedFile ? $cover : null;
        if ($cover) {
            $this->validateCover($cover);
        }
        if ($gpx) {
            // The legacy handler's own checks (still applied after the storage plugin)
            if ($gpx->getSize() > 15 * 1024 * 1024 || strtolower($gpx->getClientOriginalExtension()) !== 'gpx') {
                throw new MobileError('altaroam_gpx_size', 'Το GPX πρέπει να είναι έγκυρο αρχείο έως 15 MB.', 400);
            }
        }

        $fields = [];
        foreach (self::SHORT_FIELDS as $key => $limit) {
            $value = Text::sanitizeText($this->param($request, $key));
            if (Text::length($value) > $limit) {
                throw new MobileError('altaroam_route_field_too_long', 'Κάποιο πεδίο είναι μεγαλύτερο από το επιτρεπτό όριο.', 400);
            }
            $fields[$key] = $value;
        }
        foreach (['highlights', 'tips', 'attention'] as $key) {
            $value = Text::sanitizeTextarea($this->param($request, $key));
            if (Text::length($value) > 3000) {
                throw new MobileError('altaroam_route_field_too_long', 'Κάποιο πεδίο είναι μεγαλύτερο από το επιτρεπτό όριο.', 400);
            }
            $fields[$key] = $value;
        }

        $stored = [];
        try {
            $route = DB::transaction(function () use ($user, $title, $overview, $description, $fields, $mapUrl, $cover, $gpx, &$stored) {
                $blank = fn (string $v) => $v === '' ? null : $v;
                [$ascent, $descent] = Parse::elevation($fields['elevation']);
                $route = Route::create([
                    'user_id' => $user->id,
                    'title' => $title,
                    'slug' => $this->uniqueSlug($title),
                    'status' => 'pending',
                    'excerpt' => $overview,
                    'body' => $description,
                    'overview' => $overview,
                    'description' => $description,
                    'location' => $blank($fields['location']),
                    'distance_raw' => $blank($fields['distance']),
                    'distance_km' => Parse::distanceKm($fields['distance']),
                    'duration_raw' => $blank($fields['duration']),
                    'duration_minutes' => Parse::durationMinutes($fields['duration']),
                    'elevation_raw' => $blank($fields['elevation']),
                    'ascent_m' => $ascent,
                    'descent_m' => $descent,
                    'difficulty' => Parse::difficulty($fields['difficulty']),
                    'difficulty_raw' => $blank($fields['difficulty']),
                    'season' => $blank($fields['season']),
                    'start_point' => $blank($fields['start_point']),
                    'end_point' => $blank($fields['end_point']),
                    'route_type' => $blank($fields['route_type']),
                    'suitable_for' => $blank($fields['suitable_for']),
                    'highlights' => $blank($fields['highlights']),
                    'tips' => $blank($fields['tips']),
                    'attention' => $blank($fields['attention']),
                    'wikiloc_embed_raw' => $blank($mapUrl),
                    'wikiloc_id' => Parse::wikilocId($mapUrl),
                ]);

                if ($cover) {
                    $media = $this->storeCover($cover, $user, $route, $stored);
                    $route->forceFill(['thumbnail_media_id' => $media->id])->save();
                }
                if ($gpx) {
                    $this->storeGpx($gpx, $route, $stored);
                }

                return $route;
            });
        } catch (MobileError $e) {
            $this->cleanup($stored);

            throw $e;
        } catch (Throwable $e) {
            $this->cleanup($stored);
            report($e);

            throw new MobileError('altaroam_route_create_failed', 'Η διαδρομή δεν αποθηκεύτηκε. Δοκίμασε ξανά.', 500);
        }

        RateLimit::hit($rateKey, 3600);

        return $this->json([
            'id' => (int) $route->id,
            'status' => 'pending',
            'message' => 'Η διαδρομή αποθηκεύτηκε και βρίσκεται σε αναμονή για έλεγχο.',
        ], 201);
    }

    private function validateCover(UploadedFile $cover): void
    {
        if (! $cover->isValid()) {
            throw new MobileError('altaroam_upload_failed', 'Το αρχείο δεν ανέβηκε σωστά. Δοκίμασε ξανά.', 400);
        }
        if ($cover->getSize() <= 0 || $cover->getSize() > 8 * 1024 * 1024) {
            throw new MobileError('altaroam_cover_size', 'Η φωτογραφία πρέπει να είναι μικρότερη από 8 MB.', 400);
        }
        $ext = strtolower($cover->getClientOriginalExtension());
        $mime = (string) $cover->getMimeType();
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || @getimagesize($cover->getRealPath()) === false) {
            throw new MobileError('altaroam_cover_type', 'Η φωτογραφία πρέπει να είναι JPG, PNG ή WebP.', 400);
        }
    }

    private function storeCover(UploadedFile $cover, User $user, Route $route, array &$stored): Media
    {
        $disk = Storage::disk('uploads');
        $dir = now()->format('Y/m');
        $base = Str::slug(pathinfo($cover->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'route-cover';
        $ext = strtolower($cover->getClientOriginalExtension()) === 'jpeg' ? 'jpg' : strtolower($cover->getClientOriginalExtension());
        $name = "{$base}.{$ext}";
        for ($i = 1; $disk->exists("{$dir}/{$name}"); $i++) {
            $name = "{$base}-{$i}.{$ext}";
        }
        $path = $disk->putFileAs($dir, $cover, $name);
        if ($path === false) {
            throw new MobileError('altaroam_cover_upload', 'Η φωτογραφία δεν αποθηκεύτηκε. Δοκίμασε ξανά.', 400);
        }
        $stored[] = $path;
        [$width, $height] = @getimagesize($cover->getRealPath()) ?: [null, null];

        return Media::create([
            'disk' => 'uploads',
            'path' => $path,
            'mime' => $cover->getMimeType(),
            'width' => $width,
            'height' => $height,
            'size' => $cover->getSize(),
            'sizes' => null,
            'title' => $base,
            'uploaded_by' => $user->id,
            'attached_to_type' => Route::class,
            'attached_to_id' => $route->id,
        ]);
    }

    private function storeGpx(UploadedFile $gpx, Route $route, array &$stored): void
    {
        $disk = Storage::disk('uploads');
        $original = (string) $gpx->getClientOriginalName();
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'route';
        // Unguessable name: files on the uploads disk are public, and pending routes' tracks are not
        $path = "altaroam-gpx/{$route->id}-{$base}-".Str::lower(Str::random(10)).'.gpx';
        if ($disk->putFileAs('altaroam-gpx', $gpx, basename($path)) === false) {
            throw new MobileError('altaroam_gpx_upload', 'Το GPX δεν αποθηκεύτηκε. Δοκίμασε ξανά.', 400);
        }
        $stored[] = $path;
        [$min, $max] = GpxValidator::elevationRange((string) file_get_contents($gpx->getRealPath()));
        RouteGpxFile::create([
            'route_id' => $route->id,
            'disk' => 'uploads',
            'path' => $path,
            'original_name' => $original,
            'size' => $gpx->getSize(),
            'min_ele' => $min,
            'max_ele' => $max,
            'legacy_url' => null,
        ]);
        $route->forceFill(['gpx_min_ele' => $min, 'gpx_max_ele' => $max])->save();
    }

    private function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('uploads')->delete($path);
        }
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 180, '') ?: 'route';
        $slug = $base;
        for ($i = 2; Route::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function mine(Request $request): JsonResponse
    {
        $user = MobileAuth::user($request);
        $map = ['published' => 'publish', 'pending' => 'pending', 'draft' => 'draft'];
        $routes = RoutePayload::query()->where('user_id', $user->id)->whereIn('status', array_keys($map))
            ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        $counts = ['total' => 0, 'publish' => 0, 'pending' => 0, 'draft' => 0, 'future' => 0, 'private' => 0];
        $items = [];
        foreach ($routes as $route) {
            $status = $map[$route->status];
            $item = RoutePayload::make($route);
            $item['post_status'] = $status;
            $item['status_label'] = self::STATUS_LABELS[$status];
            $item['submitted_at'] = RoutePayload::atom($route->published_at ?? $route->created_at);
            if ($status !== 'publish') {
                $item['permalink'] = '';
            }
            $items[] = $item;
            $counts['total']++;
            $counts[$status]++;
        }

        return $this->json(['items' => $items, 'counts' => $counts]);
    }
}
