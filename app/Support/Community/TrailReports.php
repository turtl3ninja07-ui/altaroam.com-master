<?php

namespace App\Support\Community;

use App\Mobile\Payloads\RoutePayload;
use App\Models\Route;
use App\Models\TrailReport;
use App\Models\User;
use App\Support\Dashboard\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use RuntimeException;

/**
 * Trail reports from the website form and the app API (the PWA keeps its own
 * FieldController::createReport). Stored as moderation_status=pending so they
 * land in the admin moderation queue (admin.trail-reports.*); the reporter is
 * emailed by TrailReportModerationObserver once a moderator decides.
 */
class TrailReports
{
    public const TRAIL_RATINGS = ['good', 'moderate', 'problem'];

    public const MARKING_RATINGS = ['good', 'moderate', 'bad'];

    public const WATER = ['yes', 'no', 'unknown'];

    /** Successful submissions per user and hour (website and app share the quota). */
    public const MAX_PER_HOUR = 5;

    public static function rules(): array
    {
        return [
            'categories' => ['nullable', 'array', 'max:10'],
            'categories.*' => ['string', Rule::in(RoutePayload::REPORT_CATEGORIES)],
            'trail_rating' => ['nullable', Rule::in(self::TRAIL_RATINGS)],
            'marking_rating' => ['nullable', Rule::in(self::MARKING_RATINGS)],
            'water_status' => ['nullable', Rule::in(self::WATER)],
            'comment' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ];
    }

    /** Validator with the "pick at least a category or a trail rating" check. */
    public static function validator(array $input): Validator
    {
        return validator($input, self::rules(), [], __('reports.attributes'))->after(function ($validator) use ($input) {
            if (empty($input['categories']) && empty($input['trail_rating'])) {
                $validator->errors()->add('categories', __('reports.errors.empty'));
            }
        });
    }

    /** Minutes until the user may send another report, or null when allowed. */
    public static function throttledFor(User $user): ?int
    {
        $key = 'trail-reports:'.$user->id;
        if (! RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            return null;
        }

        return max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
    }

    /** @param  array  $data  validated rules() input */
    public static function store(User $user, Route $route, array $data, ?UploadedFile $photo): TrailReport
    {
        $report = DB::transaction(function () use ($data, $route, $user, $photo) {
            $report = TrailReport::create([
                'route_id' => $route->id,
                'user_id' => $user->id,
                'categories' => array_values(array_unique($data['categories'] ?? [])),
                'comment' => trim(strip_tags((string) ($data['comment'] ?? ''))),
                'trail_rating' => $data['trail_rating'] ?? '',
                'marking_rating' => $data['marking_rating'] ?? '',
                'water_status' => $data['water_status'] ?? '',
                'latitude' => isset($data['latitude']) ? round((float) $data['latitude'], 7) : null,
                'longitude' => isset($data['longitude']) ? round((float) $data['longitude'], 7) : null,
                'severity' => RoutePayload::severity($data['categories'] ?? []),
                'maintenance_status' => 'open',
                'moderation_status' => 'pending',
            ]);

            if ($photo) {
                try {
                    $media = Uploads::storeImage($photo, $user, $report, 'report-'.$report->id);
                } catch (RuntimeException) {
                    throw ValidationException::withMessages(['photo' => __('reports.errors.photo')]);
                }
                $report->forceFill(['photo_media_id' => $media->id])->save();
            }

            return $report;
        });

        RateLimiter::hit('trail-reports:'.$user->id, 3600);

        return $report;
    }
}
