<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutingMessage extends Model
{
    protected $table = 'outing_messages';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
