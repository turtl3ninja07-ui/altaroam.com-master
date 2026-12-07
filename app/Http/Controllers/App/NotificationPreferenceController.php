<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Notify\Notify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notification settings: push on/off per type (all on by default; the inbox
 * always keeps the entry) and the account-wide email switch
 * (users.email_notifications, the same one as the website's profile page).
 *
 * @tags Notifications
 */
class NotificationPreferenceController extends Controller
{
    /** Current settings, with a label per type in the request language. */
    public function show(Request $request): JsonResponse
    {
        return $this->respond($request->user());
    }

    /** Change settings. Send only what changes, e.g. {"push": {"hazard_alert": false}} or {"email": false}. */
    public function update(Request $request): JsonResponse
    {
        $rules = [
            /** Activity emails on/off. */
            'email' => ['sometimes', 'boolean'],
            /** Push on/off per type. */
            'push' => ['sometimes', 'array:'.implode(',', Notify::TYPES)],
        ];
        foreach (Notify::TYPES as $type) {
            $rules["push.{$type}"] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($rules);
        $user = $request->user();

        if (array_key_exists('email', $data)) {
            $user->forceFill(['email_notifications' => (bool) $data['email']])->save();
        }
        foreach ($data['push'] ?? [] as $type => $on) {
            NotificationPreference::updateOrCreate(['user_id' => $user->id, 'type' => $type], ['push' => (bool) $on]);
        }

        return $this->respond($user);
    }

    private function respond(User $user): JsonResponse
    {
        $push = Notify::preferences($user);

        return response()->json(['data' => [
            'email' => (bool) ($user->email_notifications ?? true),
            'push' => $push,
            'types' => collect($push)->map(fn ($on, $type) => [
                'type' => $type,
                'label' => __("app_notifications.labels.{$type}"),
                'push' => $on,
            ])->values()->all(),
        ]]);
    }
}
