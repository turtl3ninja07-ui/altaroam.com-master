<?php

namespace App\Http\Resources\App;

use App\Models\AppDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A push device registered by the signed-in user.
 *
 * @mixin AppDevice
 */
class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'token' => (string) $this->token,
            /** expo | fcm */
            'provider' => (string) $this->provider,
            /** ios | android | web */
            'platform' => (string) $this->platform,
            'app_version' => $this->app_version,
            'locale' => (string) $this->locale,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
        ];
    }
}
