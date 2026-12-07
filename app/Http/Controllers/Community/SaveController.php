<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Route;
use App\Support\Community\Saved;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * POST /routes/{trail}/save — heart button on route cards and pages. Toggles
 * a row of the shared `favorites` table, so the PWA's favorites (mobile API
 * /favorites) and the website stay in sync.
 */
class SaveController extends Controller
{
    public function toggle(Request $request, Route $trail): JsonResponse|RedirectResponse
    {
        abort_unless($trail->status === 'published', 404);
        $user = $request->user();
        $locale = HikeLogController::locale($request);

        $exists = Favorite::where('user_id', $user->id)->where('route_id', $trail->id)->exists();
        $save = $request->has('saved') ? $request->boolean('saved') : ! $exists;

        Saved::setSaved($user, $trail, $save);

        $message = __($save ? 'community.saved.added' : 'community.saved.removed');
        if ($request->expectsJson()) {
            return response()->json(['saved' => $save, 'message' => $message]);
        }

        $back = url()->previous();

        return redirect()->to($back && $back !== url()->current() ? $back : lroute('routes.show', $trail, $locale))
            ->with('status', $message);
    }
}
