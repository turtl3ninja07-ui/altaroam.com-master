<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

class GuideSection extends Model
{
    use HasTranslations;

    protected $table = 'guide_sections';

    protected array $translatable = ['title', 'content', 'box_content'];

    protected $guarded = [];

    public $timestamps = false;
}
