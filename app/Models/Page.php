<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['blocks' => 'array'];
    }

    public function translation(string $locale): ?self
    {
        if (! $this->translation_group_id) {
            return null;
        }

        return self::where('translation_group_id', $this->translation_group_id)
            ->where('locale', $locale)->first();
    }
}
