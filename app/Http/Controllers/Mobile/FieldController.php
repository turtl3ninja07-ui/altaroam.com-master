<?php

namespace App\Http\Controllers\Mobile;

use App\Mobile\MobileAuth;
use App\Mobile\MobileError;
use App\Mobile\Payloads\RoutePayload;
use App\Mobile\RateLimit;
use App\Mobile\Text;
use App\Models\Media;
use App\Models\TrailReport;
use App\Models\WaterPoint;
use App\Models\WaterReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Trail condition reports and water point confirmations (moderated: stored as pending). */
class FieldController extends MobileController
{
    public function reports(int $id): JsonResponse
    {
        $this->publishedRoute($id);

        return $this->json(RoutePayload::reportsData($id, 10));
    }

    public function createReport(Request $request, int $id): JsonResponse
    {
        $user = MobileAuth::user($request);
        $this->publishedRoute($id);
        $rateKey = 'report_'.$user->id;
        if (RateLimit::count($rateKey) >= 12) {
            throw new MobileError('altaroam_report_rate', 'Έχεις στείλει πολλές αναφορές. Δοκίμασε ξανά αργότερα.', 429);
        }

        $categories = self::cleanCategories($this->param($request, 'categories'));
        $trail = Text::sanitizeKey($this->param($request, 'trail_rating'));
        $marking = Text::sanitizeKey($this->param($request, 'marking_rating'));
        $water = Text::sanitizeKey($this->param($request, 'water_status'));
        if (! $categories && ! in_array($trail, ['good', 'moderate', 'problem'], true)) {
            throw new MobileError('altaroam_report_empty', 'Επίλεξε τουλάχιστον μία κατάσταση.', 400);
        }
        $trail = in_array($trail, ['good', 'moderate', 'problem'], true) ? $trail : '';
        $marking = in_array($marking, ['good', 'moderate', 'bad'], true) ? $marking : '';
        $water = in_array($water, ['yes', 'no', 'unknown'], true) ? $water : '';
        $comment = Text::sanitizeTextarea($this->param($request, 'comment'));
        if (Text::length($comment) > 1000) {
            throw new MobileError('altaroam_report_comment', 'Το σχόλιο είναι πολύ μεγάλο.', 400);
        }

        $photo = $request->file('photo');
        $photo = $photo instanceof UploadedFile ? $photo : null;
        if ($photo) {
            if (! $photo->isValid() || $photo->getSize() > 6 * 1024 * 1024) {
                throw new MobileError('altaroam_report_photo', 'Η φωτογραφία πρέπει να είναι JPG, PNG ή WebP και έως 6 MB.', 400);
            }
            if (! in_array(strtolower($photo->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)
                || ! in_array($photo->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw new MobileError('altaroam_report_photo_type', 'Ο τύπος φωτογραφίας δεν υποστηρίζεται.', 400);
            }
        }

        $coordinate = function (string $key) use ($request) {
            $value = $this->param($request, $key);

            return $value !== null && $value !== '' && is_scalar($value) ? (float) $value : null;
        };
        $report = TrailReport::create([
            'route_id' => $id,
            'user_id' => $user->id,
            'categories' => $categories,
            'comment' => $comment,
            'trail_rating' => $trail,
            'marking_rating' => $marking,
            'water_status' => $water,
            'latitude' => $coordinate('latitude'),
            'longitude' => $coordinate('longitude'),
            'moderation_status' => 'pending',
        ]);

        if ($photo) {
            $path = Storage::disk('uploads')->putFileAs(now()->format('Y/m'), $photo,
                'report-'.$report->id.'-'.Str::random(6).'.'.strtolower($photo->getClientOriginalExtension()));
            if ($path === false) {
                $report->delete();

                throw new MobileError('altaroam_report_photo_upload', 'Η φωτογραφία δεν αποθηκεύτηκε.', 400);
            }
            [$w, $h] = @getimagesize($photo->getRealPath()) ?: [null, null];
            $media = Media::create([
                'disk' => 'uploads', 'path' => $path, 'mime' => $photo->getMimeType(), 'width' => $w, 'height' => $h,
                'size' => $photo->getSize(), 'uploaded_by' => $user->id,
                'attached_to_type' => TrailReport::class, 'attached_to_id' => $report->id,
            ]);
            $report->forceFill(['photo_media_id' => $media->id])->save();
        }
        RateLimit::hit($rateKey, 3600);

        return $this->json(['id' => (int) $report->id, 'status' => 'pending', 'message' => 'Η αναφορά αποθηκεύτηκε και θα εμφανιστεί μετά τον έλεγχο.'], 201);
    }

    /** JSON string (the PWA sends JSON.stringify([...])), CSV/whitespace list or array. */
    public static function cleanCategories(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', $value);
        }
        $value = is_array($value) ? $value : [];

        return array_values(array_unique(array_intersect(array_map(fn ($v) => Text::sanitizeKey(is_scalar($v) ? (string) $v : ''), $value), RoutePayload::REPORT_CATEGORIES)));
    }

    public function waterPoints(int $id): JsonResponse
    {
        $this->publishedRoute($id);

        return $this->json(['items' => RoutePayload::waterPoints($id)]);
    }

    public function createWaterReport(Request $request, int $id): JsonResponse
    {
        $user = MobileAuth::user($request);
        $point = WaterPoint::where('status', 'published')->find($id);
        if (! $point) {
            throw new MobileError('altaroam_water_point_not_found', 'Το σημείο νερού δεν βρέθηκε.', 404);
        }
        $rateKey = 'water_'.$user->id;
        if (RateLimit::count($rateKey) >= 12) {
            throw new MobileError('altaroam_water_rate', 'Έχεις στείλει πολλές επιβεβαιώσεις. Δοκίμασε ξανά αργότερα.', 429);
        }
        $status = Text::sanitizeKey($this->param($request, 'status'));
        if (! in_array($status, ['yes', 'no', 'unknown'], true)) {
            throw new MobileError('altaroam_water_status', 'Επίλεξε έγκυρη κατάσταση νερού.', 400);
        }
        $report = WaterReport::create([
            'water_point_id' => $point->id,
            'user_id' => $user->id,
            'status' => $status,
            'comment' => Text::sanitizeTextarea($this->param($request, 'comment')),
            'moderation_status' => 'pending',
        ]);
        RateLimit::hit($rateKey, 3600);

        return $this->json(['id' => (int) $report->id, 'status' => 'pending', 'message' => 'Η επιβεβαίωση αποθηκεύτηκε και θα εμφανιστεί μετά τον έλεγχο.'], 201);
    }
}
