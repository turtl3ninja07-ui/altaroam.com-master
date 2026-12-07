<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Resources\App\AppNotificationResource;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The in-app inbox: moderation results, event sign-ups and reminders, hazard
 * alerts on saved routes, new routes in followed regions, join decisions,
 * stay request updates. Newest first.
 *
 * @tags Notifications
 */
class NotificationController extends Controller
{
    /** The inbox, newest first (20 per page). `meta.unread_count` counts all unread. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** Only unread notifications. */
            'unread' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $user = $request->user();

        $page = AppNotification::where('user_id', $user->id)
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 20))
            ->withQueryString();

        return AppNotificationResource::collection($page)
            ->additional(['meta' => ['unread_count' => $this->unread($user->id)]]);
    }

    /** Number of unread notifications (for the badge). */
    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['unread_count' => $this->unread($request->user()->id)]);
    }

    /** Mark one notification as read. */
    public function read(Request $request, int $notification): AppNotificationResource
    {
        $model = $this->find($request, $notification);
        if (! $model->read_at) {
            $model->forceFill(['read_at' => now()])->save();
        }

        return new AppNotificationResource($model);
    }

    /** Mark every notification as read. */
    public function readAll(Request $request): JsonResponse
    {
        $updated = AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['updated' => $updated, 'unread_count' => 0]);
    }

    /** Delete one notification. */
    public function destroy(Request $request, int $notification): Response
    {
        $this->find($request, $notification)->delete();

        return response()->noContent();
    }

    private function find(Request $request, int $id): AppNotification
    {
        return AppNotification::where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function unread(int $userId): int
    {
        return AppNotification::where('user_id', $userId)->whereNull('read_at')->count();
    }
}
