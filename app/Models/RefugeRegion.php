<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class RefugeRegion extends Model
{
    use HasTranslations;

    protected $table = 'refuge_regions';

    protected array $translatable = ['name', 'description'];

    protected $guarded = [];

    public $timestamps = false;
}
