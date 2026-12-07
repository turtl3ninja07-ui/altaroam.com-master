<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\Route;
use App\Models\RouteRating;
use App\Support\Community\Ratings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** POST /routes/{trail}/rating — standalone star rating and/or difficulty vote (one per user and route). */
class RatingController extends Controller
{
    public function store(Request $request, Route $trail): JsonResponse|RedirectResponse
    {
        abort_unless($trail->status === 'published', 404);
        $locale = HikeLogController::locale($request);

        $validator = validator($request->all(), [
            'rating' => ['nullable', 'integer', 'between:1,5', 'required_without:difficulty'],
            'difficulty' => ['nullable', Rule::in(RouteRating::DIFFICULTIES), 'required_without:rating'],
        ], [], __('community.attributes'));

        if ($request->expectsJson()) {
            $data = $validator->validate();
        } elseif ($validator->fails()) {
            return redirect()->to(lroute('routes.show', $trail, $locale).'#hikes')->withErrors($validator, 'rating');
        } else {
            $data = $validator->validated();
        }

        Ratings::save($request->user(), $trail, isset($data['rating']) ? (int) $data['rating'] : null, $data['difficulty'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(Ratings::summary($trail) + ['message' => __('community.ratings.saved')]);
        }

        return redirect()->to(lroute('routes.show', $trail, $locale).'#hikes')->with('hike_status', __('community.ratings.saved'));
    }
}
