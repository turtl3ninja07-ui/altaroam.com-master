<?php

namespace App\Support\Community;

use App\Models\HikeLog;
use App\Models\HikeLogPhoto;
use App\Models\HikeLogReport;
use App\Models\Route;
use App\Models\RouteRating;
use App\Models\User;
use App\Support\Dashboard\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Writing hike logs (route page form, Contributor Hub "My hikes" and the app API):
 * create with photos + rating, edit (remove / add / place photos), delete, flag.
 * Validation messages are thrown as ValidationException (default error bag);
 * the web controllers move them to their own bag.
 */
class HikeLogs
{
    /** Logged hikes per user and hour (website and app share the quota). */
    public const MAX_PER_HOUR = 10;

    public const REPORT_MAX = 5000;

    /** Validation rules of a hike log (route page form, dashboard edit form, app API). */
    public static function rules(): array
    {
        return [
            'hiked_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->addDay()->toDateString()],
            'report' => ['nullable', 'string', 'max:'.self::REPORT_MAX],
            'conditions' => ['nullable', 'array', 'max:'.count(HikeLog::CONDITIONS)],
            'conditions.*' => ['string', Rule::in(HikeLog::CONDITIONS)],
            'is_public' => ['nullable', 'boolean'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'difficulty' => ['nullable', Rule::in(RouteRating::DIFFICULTIES)],
            'photos' => ['nullable', 'array', 'max:'.HikeLog::MAX_PHOTOS],
            'photos.*' => array_values(array_diff(Uploads::imageRules(true), ['required'])),
        ];
    }

    public static function rateKey(User $user): string
    {
        return 'hike-logs:'.$user->id;
    }

    /** Minutes until the user may log another hike, or null when allowed. */
    public static function throttledFor(User $user): ?int
    {
        $key = self::rateKey($user);
        if (! RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            return null;
        }

        return max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
    }

    /**
     * Log a hike: report, conditions, photos (EXIF GPS kept server-side), the
     * optional rating / difficulty vote, and the app's "completed" entry.
     *
     * @param  array  $data  validated rules() input
     * @param  list<UploadedFile>  $photos
     */
    public static function create(User $user, Route $route, array $data, array $photos, bool $public): HikeLog
    {
        $log = DB::transaction(function () use ($data, $route, $user, $photos, $public) {
            $log = HikeLog::create([
                'user_id' => $user->id,
                'route_id' => $route->id,
                'hiked_on' => $data['hiked_on'],
                'report' => Html::sanitizeOrNull($data['report'] ?? null),
                'conditions' => Hikes::conditions($data['conditions'] ?? []),
                'is_public' => $public,
                'moderation_status' => 'published',
            ]);
            $log->setRelation('route', $route);

            $track = HikePhotos::track($route);
            foreach (array_values($photos) as $i => $file) {
                try {
                    HikePhotos::store($file, $user, $log, $i, $track);
                } catch (RuntimeException) {
                    throw ValidationException::withMessages(['photos' => __('community.errors.photo')]);
                }
            }

            Ratings::save($user, $route, isset($data['rating']) ? (int) $data['rating'] : null, $data['difficulty'] ?? null, $log);
            Hikes::syncCompletion($log);

            return $log;
        });

        RateLimiter::hit(self::rateKey($user), 3600);

        return $log;
    }

    /**
     * Edit a log: fields, removed photos, placement (photo id => km along the
     * track; null clears a manual placement), new photos, rating.
     *
     * @param  array  $data  validated rules() input
     * @param  list<int>  $remove  photo ids to delete
     * @param  array<int, float|string|null>  $place
     * @param  list<UploadedFile>  $photos
     */
    public static function update(HikeLog $log, User $user, array $data, bool $public, array $remove = [], array $place = [], array $photos = []): HikeLog
    {
        $log->loadMissing(['route.gpx', 'photos']);
        $remove = array_map('intval', $remove);
        $kept = $log->photos->reject(fn (HikeLogPhoto $p) => in_array($p->id, $remove, true));
        $photos = array_values($photos);
        if ($kept->count() + count($photos) > HikeLog::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => __('community.errors.too_many_photos', ['max' => HikeLog::MAX_PHOTOS])]);
        }

        DB::transaction(function () use ($user, $log, $data, $public, $remove, $place, $kept, $photos) {
            $log->update([
                'hiked_on' => $data['hiked_on'],
                'report' => Html::sanitizeOrNull($data['report'] ?? null),
                'conditions' => Hikes::conditions($data['conditions'] ?? []),
                'is_public' => $public,
            ]);

            foreach ($log->photos->filter(fn (HikeLogPhoto $p) => in_array($p->id, $remove, true)) as $photo) {
                self::deletePhoto($photo);
            }

            // Manual placement: km along the track → nearest track point
            $track = HikePhotos::track($log->route);
            if ($track) {
                foreach ($kept as $photo) {
                    if (! array_key_exists($photo->id, $place)) {
                        continue;
                    }
                    $km = $place[$photo->id];
                    if ($km === null || $km === '') {
                        if ($photo->location_source === 'manual') {
                            $photo->update(['latitude' => null, 'longitude' => null, 'location_source' => null]);
                        }

                        continue;
                    }
                    $current = $photo->isPlaced() ? round((float) HikePhotos::kmAt($track, $photo->latitude, $photo->longitude), 1) : null;
                    if ($current !== null && abs($current - (float) $km) < 0.05) {
                        continue; // unchanged (keeps the exact EXIF position)
                    }
                    [$lat, $lng] = HikePhotos::pointAtKm($track, min((float) $km, HikePhotos::lengthKm($track)));
                    $photo->update(['latitude' => round($lat, 7), 'longitude' => round($lng, 7), 'location_source' => 'manual']);
                }
            }

            $position = (int) $kept->max('position') + 1;
            foreach ($photos as $i => $file) {
                try {
                    HikePhotos::store($file, $user, $log, $position + $i, $track);
                } catch (RuntimeException) {
                    throw ValidationException::withMessages(['photos' => __('community.errors.photo')]);
                }
            }

            Ratings::save($user, $log->route, isset($data['rating']) ? (int) $data['rating'] : null, $data['difficulty'] ?? null, $log);
        });

        $log->unsetRelation('photos');

        return $log;
    }

    /** Delete a log with its photos; the rating stays (unlinked from the log). */
    public static function delete(HikeLog $log): void
    {
        DB::transaction(function () use ($log) {
            foreach ($log->photos as $photo) {
                self::deletePhoto($photo);
            }
            RouteRating::where('hike_log_id', $log->id)->update(['hike_log_id' => null]);
            $log->delete();
        });
    }

    /**
     * Flag a public log: the first report of a user hides the log
     * (moderation_status=reported) until an editor reviews it.
     */
    public static function report(HikeLog $log, User $user, ?string $reason): void
    {
        DB::transaction(function () use ($log, $user, $reason) {
            $report = HikeLogReport::firstOrCreate(
                ['hike_log_id' => $log->id, 'user_id' => $user->id],
                ['reason' => trim(strip_tags((string) $reason))],
            );
            if ($report->wasRecentlyCreated) {
                $log->forceFill([
                    'reports_count' => $log->reports()->count(),
                    'moderation_status' => 'reported',
                ])->save();
            }
        });
    }

    public static function deletePhoto(HikeLogPhoto $photo): void
    {
        $media = $photo->media;
        $photo->delete();
        if ($media && $media->disk === 'uploads') {
            Storage::disk('uploads')->delete($media->path);
            $media->delete();
        }
    }
}
