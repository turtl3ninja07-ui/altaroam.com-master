<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\DeviceResource;
use App\Models\AppDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Push devices. The app registers its Expo (or FCM) token after sign-in and on
 * every start; logging out does not remove it, call DELETE /devices/{token} for that.
 *
 * @tags Notifications
 */
class DeviceController extends Controller
{
    /**
     * Register or refresh this device's push token (201 when new). A token seen on another account moves to this one.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /** The Expo push token (ExponentPushToken[…]) or the FCM registration token. */
            'token' => ['required', 'string', 'max:255'],
            'provider' => ['required', 'string', Rule::in(AppDevice::PROVIDERS)],
            'platform' => ['required', 'string', Rule::in(AppDevice::PLATFORMS)],
            'app_version' => ['nullable', 'string', 'max:32'],
        ]);

        $device = AppDevice::updateOrCreate(['token' => $data['token']], [
            'user_id' => $request->user()->id,
            'provider' => $data['provider'],
            'platform' => $data['platform'],
            'app_version' => $data['app_version'] ?? null,
            'locale' => app()->getLocale(),
            'last_seen_at' => now(),
        ]);

        return (new DeviceResource($device))->response()->setStatusCode($device->wasRecentlyCreated ? 201 : 200);
    }

    /** Stop push notifications to this device (e.g. on log out). Always 204. */
    public function destroy(Request $request, string $token): Response
    {
        AppDevice::where('user_id', $request->user()->id)->where('token', $token)->delete();

        return response()->noContent();
    }
}
