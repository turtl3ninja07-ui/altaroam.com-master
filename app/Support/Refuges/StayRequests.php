<?php

namespace App\Support\Refuges;

use App\Mail\Notices\NoticeMail;
use App\Mail\Notices\StayRequested;
use App\Mail\Notices\StayRequestReceived;
use App\Models\Refuge;
use App\Models\RefugeRequest;

/**
 * "Request a stay" submissions (web form and app API): validation rules, storing
 * the request and emailing the refuge (contact email → manager → CONTACT_EMAIL)
 * and the requester. It is a request, never a confirmed booking.
 */
class StayRequests
{
    /** Validation rules for a stay request. */
    public static function rules(): array
    {
        return [
            'arrival_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:'.now()->addMonths(18)->toDateString()],
            'nights' => ['required', 'integer', 'min:1', 'max:14'],
            'people' => ['required', 'integer', 'min:1', 'max:60'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[\d\s+()\-.]{6,}$/'],
            'message' => ['nullable', 'string', 'max:3000'],
            'consent' => ['accepted'],
        ];
    }

    /** Localised field names for the validation messages. */
    public static function attributes(): array
    {
        return [
            'arrival_date' => __('stays.form.arrival'),
            'nights' => __('stays.form.nights'),
            'people' => __('stays.form.people'),
            'name' => __('stays.form.name'),
            'email' => __('stays.form.email'),
            'phone' => __('stays.form.phone'),
            'message' => __('stays.form.message'),
            'consent' => __('stays.form.consent_short'),
        ];
    }

    /** Stores a validated request and sends both emails. */
    public static function submit(Refuge $refuge, array $data, ?int $userId, ?string $ip): RefugeRequest
    {
        $refuge->loadMissing('managerUser', 'translations');
        $to = $refuge->stayRequestEmail();

        $stay = RefugeRequest::create([
            'refuge_id' => $refuge->id,
            'user_id' => $userId,
            'arrival_date' => $data['arrival_date'],
            'nights' => (int) $data['nights'],
            'people' => (int) $data['people'],
            'name' => trim(strip_tags($data['name'])),
            'email' => trim($data['email']),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'message' => filled($data['message'] ?? null) ? trim(strip_tags($data['message'])) : null,
            'locale' => app()->getLocale(),
            'status' => 'new',
            'notified_email' => $to,
            'ip' => $ip,
        ]);

        // The refuge gets the email in its manager's language (Greek by default)
        NoticeMail::deliver($to, new StayRequested($stay), $refuge->contact_email ? 'el' : ($refuge->managerUser?->locale ?? 'el'));
        NoticeMail::deliver($stay->email, new StayRequestReceived($stay), $stay->locale);

        return $stay;
    }
}
