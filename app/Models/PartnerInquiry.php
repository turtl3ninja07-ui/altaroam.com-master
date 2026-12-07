<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Become a partner" form submission. */
class PartnerInquiry extends Model
{
    public const STATUSES = ['new', 'contacted', 'archived'];

    protected $guarded = ['id'];
}
