<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizationMember extends Model
{
    protected $table = 'organization_members';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }
}
