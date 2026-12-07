<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmergencyCard extends Model
{
    protected $table = 'emergency_cards';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['planned_start' => 'datetime', 'planned_return' => 'datetime', 'checkin_deadline' => 'datetime', 'created_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
