<?php

namespace App\Support\Notify\Push;

use App\Models\AppDevice;
use Illuminate\Support\Collection;

interface PushProvider
{
    /**
     * Sends the message to the devices.
     *
     * @param  Collection<int, AppDevice>  $devices
     * @return list<string> tokens the service reported as no longer registered (to delete)
     */
    public function send(Collection $devices, PushMessage $message): array;
}
