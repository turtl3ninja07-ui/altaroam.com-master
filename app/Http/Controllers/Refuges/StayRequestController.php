<?php

namespace App\Http\Controllers\Refuges;

use App\Http\Controllers\Controller;
use App\Models\Refuge;
use App\Support\Refuges\StayRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * "Request a stay" form on the refuge page. Stored in refuge_requests, emailed
 * to the refuge (contact email → manager → CONTACT_EMAIL) and confirmed to the
 * requester (App\Support\Refuges\StayRequests). It is a request, never a confirmed booking.
 */
class StayRequestController extends Controller
{
    public function store(Request $request, Refuge $refuge): RedirectResponse
    {
        abort_unless($refuge->status === 'published' && $refuge->accepts_requests, 404);

        $back = redirect()->to(lroute('refuges.show', $refuge).'#stay-request');

        // Honeypot: bots fill the hidden "website" field
        if (filled($request->input('website'))) {
            return $back->with('stay', 'sent');
        }

        $validator = Validator::make($request->all(), StayRequests::rules(), [], StayRequests::attributes());
        if ($validator->fails()) {
            return $back->withErrors($validator, 'stay')->withInput();
        }

        StayRequests::submit($refuge, $validator->validated(), $request->user()?->id, $request->ip());

        return $back->with('stay', 'sent');
    }
}
