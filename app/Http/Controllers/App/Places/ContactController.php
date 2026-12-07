<?php

namespace App\Http\Controllers\App\Places;

use App\Http\Controllers\Controller;
use App\Support\Contact\ContactForms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contact form and newsletter sign-up.
 *
 * @tags Contact
 */
class ContactController extends Controller
{
    /**
     * Send a message to the AltaRoam team.
     *
     * Stored and emailed. Name and email default to the signed-in user's when a token is sent.
     *
     * @unauthenticated
     */
    public function contact(Request $request): JsonResponse
    {
        // Honeypot (as on the site form)
        if (filled($request->input('website'))) {
            return response()->json(['message' => __('app_places.contact_sent')], 202);
        }

        if ($user = $request->user('sanctum')) {
            foreach (['name' => $user->display_name ?: $user->username, 'email' => $user->email] as $key => $value) {
                if (blank($request->input($key)) && filled($value)) {
                    $request->merge([$key => $value]);
                }
            }
        }

        $message = ContactForms::contact($request->validate(ContactForms::contactRules()), $request->ip());

        return response()->json(['data' => ['id' => (int) $message->id], 'message' => __('app_places.contact_sent')], 201);
    }

    /**
     * Subscribe to the newsletter.
     *
     * Re-subscribes an address that unsubscribed earlier.
     *
     * @unauthenticated
     */
    public function newsletter(Request $request): JsonResponse
    {
        $data = $request->validate(ContactForms::newsletterRules());

        ContactForms::subscribe($data['email'], $data['source'] ?? 'app');

        return response()->json(['message' => __('app_places.newsletter_subscribed')], 201);
    }
}
