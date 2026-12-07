<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    use HasTranslations;

    protected $table = 'activities';

    protected array $translatable = ['name'];

    protected $guarded = [];

    public $timestamps = false;
}
