<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MobileToken extends Model
{
    protected $table = 'mobile_tokens';

    protected $primaryKey = 'token_hash';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
