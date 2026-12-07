<?php

namespace App\Http\Controllers\App\Places;

use App\Http\Controllers\App\Places\Concerns\PlacesHelpers;
use App\Http\Controllers\Controller;
use App\Http\Resources\App\StayRequestResource;
use App\Models\Refuge;
use App\Models\RefugeRequest;
use App\Support\Refuges\StayRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * "Request a stay" at a refuge (a request, never a booking: the refuge answers
 * by email) and the signed-in user's requests.
 *
 * @tags Refuges
 */
class StayRequestController extends Controller
{
    use PlacesHelpers;

    /**
     * Request a stay at a refuge.
     *
     * A request, not a booking: the refuge answers by email. Works with or without a
     * token; with one, the request is linked to the account and name/email default
     * to the user's. 404 when the refuge does not take requests.
     *
     * @unauthenticated
     */
    public function store(Request $request, string $refuge): JsonResponse
    {
        $refuge = $this->findByKey(Refuge::query()->where('status', 'published'), $refuge);
        abort_unless($refuge->accepts_requests, 404);

        // Honeypot: bots fill the hidden "website" field
        if (filled($request->input('website'))) {
            return response()->json(['message' => __('app_places.stay_sent')], 202);
        }

        $user = $request->user('sanctum');
        if ($user) {
            $defaults = [
                'name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->display_name ?: $user->username),
                'email' => $user->email,
            ];
            foreach ($defaults as $key => $value) {
                if (blank($request->input($key)) && filled($value)) {
                    $request->merge([$key => $value]);
                }
            }
        }

        $data = $request->validate(StayRequests::rules(), [], StayRequests::attributes());

        $stay = StayRequests::submit($refuge, $data, $user?->id, $request->ip());

        return (new StayRequestResource($stay->setRelation('refuge', $refuge)))
            ->additional(['message' => __('app_places.stay_sent')])
            ->response()->setStatusCode(201);
    }

    /**
     * List my stay requests.
     *
     * Newest first, with their status (new, answered, archived).
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        $request->validate($this->pagingRules());

        $stays = RefugeRequest::where('user_id', $request->user()->id)
            ->with('refuge.translations')
            ->latest()->latest('id')
            ->paginate($this->perPage($request));

        return StayRequestResource::collection($stays);
    }
}
