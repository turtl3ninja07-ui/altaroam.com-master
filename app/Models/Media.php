<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $table = 'media';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sizes' => 'array'];
    }

    /** Public URL of the original, or of a generated size ("large", "medium", …) when it exists. */
    public function url(?string $size = null): ?string
    {
        if (! $this->path) {
            return null;
        }
        $file = $size ? ($this->sizes[$size]['file'] ?? null) : null;
        $dir = dirname($this->path);

        return upload_url($file ? ($dir === '.' ? '' : $dir.'/').$file : $this->path);
    }
}
