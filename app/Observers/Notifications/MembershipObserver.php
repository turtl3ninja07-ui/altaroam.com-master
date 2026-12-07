<?php

namespace App\Observers\Notifications;

use App\Mail\Activity\JoinRequestDecided;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use App\Support\Notify\Notify;

/**
 * EcoSystem join requests (organization_members.status = pending):
 * approved / rejected by a manager → email the requester. The dashboard's
 * reject action deletes the pending row; a requester withdrawing their own
 * request does not trigger a mail. The admin form syncs the pivot (no model
 * events) and calls self::decided() itself.
 */
class MembershipObserver
{
    public function updated(OrganizationMember $member): void
    {
        if ($member->wasChanged('status') && $member->getOriginal('status') === 'pending'
            && in_array($member->status, ['approved', 'rejected'], true)) {
            self::decided($member->organization_id, $member->user_id, $member->status, $member->role);
        }
    }

    public function deleted(OrganizationMember $member): void
    {
        if ($member->status === 'pending' && auth()->id() !== (int) $member->user_id) {
            self::decided($member->organization_id, $member->user_id, 'rejected', $member->role);
        }
    }

    public static function decided(int|string $organizationId, int|string $userId, string $decision, ?string $role = null): void
    {
        $organization = Organization::find($organizationId);
        if (! $organization || auth()->id() === (int) $userId) {
            return;
        }

        $user = User::find($userId);
        ActivityMailer::send($user, new JoinRequestDecided($organization, $decision, $role));
        Notify::user($user, 'join_request_decided', ['name' => fn ($locale) => $organization->tr('title', $locale)],
            ['screen' => 'organization', 'id' => $organization->id, 'slug' => $organization->slug],
            $decision === 'approved' ? 'approved' : 'rejected');
    }
}
