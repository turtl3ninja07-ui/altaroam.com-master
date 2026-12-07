<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutingMember extends Model
{
    protected $table = 'outing_members';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }
}
