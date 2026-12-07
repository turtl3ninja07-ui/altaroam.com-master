<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Normalizer;

class RouteGpxFile extends Model
{
    protected $table = 'route_gpx_files';

    protected $guarded = [];

    /**
     * The GPX XML, or null. Greek file names may be stored on disk in a
     * different Unicode normalisation (NFD on macOS) than in the database.
     */
    public function contents(): ?string
    {
        $path = $this->resolvedPath();

        return $path === null ? null : Storage::disk($this->disk ?: 'uploads')->get($path);
    }

    public function exists(): bool
    {
        return $this->resolvedPath() !== null;
    }

    /** The stored path as it exists on disk (NFC or NFD), or null. */
    public function resolvedPath(): ?string
    {
        $path = ltrim((string) $this->path, '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }
        $disk = Storage::disk($this->disk ?: 'uploads');
        foreach (array_unique([$path, Normalizer::normalize($path, Normalizer::FORM_C), Normalizer::normalize($path, Normalizer::FORM_D)]) as $candidate) {
            if ($candidate && $disk->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
