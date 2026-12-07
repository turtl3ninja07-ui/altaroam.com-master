<?php

namespace App\Observers\Safety;

use App\Jobs\NotifyHazardAlert;
use App\Models\HazardAlert;

/**
 * Published (or re-saved while still un-notified) alerts queue the "saved route"
 * email. Dispatched after commit: the admin form attaches routes/regions in the
 * same transaction, after the model itself is saved.
 */
class HazardAlertObserver
{
    public function saved(HazardAlert $alert): void
    {
        if ($alert->notified_at === null && $alert->isCurrentOrUpcoming()) {
            NotifyHazardAlert::dispatch($alert->id)->afterCommit();
        }
    }
}
