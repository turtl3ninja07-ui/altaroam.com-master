<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Push on/off for one notification type (App\Support\Notify\Notify::TYPES). No row = on. */
class NotificationPreference extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['push' => 'boolean'];
    }
}
