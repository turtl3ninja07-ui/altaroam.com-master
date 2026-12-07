<?php

namespace App\Http\Controllers\App\Community;

use App\Http\Controllers\App\Community\Concerns\FindsRoutes;
use App\Http\Controllers\Controller;
use App\Models\Route;
use App\Models\RouteRating;
use App\Models\User;
use App\Support\Community\Ratings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Route ratings: 1–5 stars and a perceived difficulty vote, one per user and
 * route (the same storage as the website's rating form and hike logs). The
 * website has no way to remove a rating, so neither does the app.
 *
 * @tags Ratings
 */
class RatingController extends Controller
{
    use FindsRoutes;

    /**
     * Rating summary of a route: average, count, difficulty votes and, with a
     * token, my own rating.
     *
     * @unauthenticated
     *
     * @param  string  $route  Route id (or slug).
     */
    public function show(Request $request, string $route): JsonResponse
    {
        $trail = $this->publishedRoute($route);

        return response()->json(['data' => $this->summary($trail, $request->user('sanctum'))]);
    }

    /**
     * Rate a route and/or vote its difficulty (at least one of the two). A value
     * that is not sent keeps what was there.
     *
     * @param  string  $route  Route id (or slug).
     */
    public function update(Request $request, string $route): JsonResponse
    {
        $trail = $this->publishedRoute($route);
        $data = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5', 'required_without:difficulty'],
            /** easy | moderate | hard */
            'difficulty' => ['nullable', Rule::in(RouteRating::DIFFICULTIES), 'required_without:rating'],
        ], [], __('community.attributes'));

        Ratings::save($request->user(), $trail, isset($data['rating']) ? (int) $data['rating'] : null, $data['difficulty'] ?? null);

        return response()->json([
            'data' => $this->summary($trail, $request->user()),
            'message' => __('community.ratings.saved'),
        ]);
    }

    /**
     * @return array{average: ?float, count: int, difficulty_votes: array<string, int>, votes: int, top_difficulty: ?string, mine: ?array{rating: ?int, difficulty: ?string}}
     */
    private function summary(Route $route, ?User $user): array
    {
        $summary = Ratings::summary($route);
        $mine = $user ? RouteRating::where('user_id', $user->id)->where('route_id', $route->id)->first() : null;

        return [
            'average' => $summary['avg'],
            'count' => $summary['count'],
            'difficulty_votes' => $summary['difficulty'],
            'votes' => $summary['votes'],
            'top_difficulty' => $summary['top'],
            'mine' => $mine ? ['rating' => $mine->rating, 'difficulty' => $mine->difficulty] : null,
        ];
    }
}
