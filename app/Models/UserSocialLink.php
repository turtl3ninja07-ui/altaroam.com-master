<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSocialLink extends Model
{
    public const NETWORKS = ['instagram', 'facebook', 'tiktok', 'youtube', 'twitter', 'linkedin', 'wikiloc', 'strava'];

    public $timestamps = false;

    protected $guarded = [];
}
