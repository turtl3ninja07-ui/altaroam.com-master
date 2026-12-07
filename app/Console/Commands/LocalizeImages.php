<?php

namespace App\Console\Commands;

use App\Models\ActionGalleryImage;
use App\Models\Media;
use App\Models\Organization;
use App\Models\RouteGalleryImage;
use App\Support\Media\RemoteImageImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('altaroam:localize-images {--host=res.cloudinary.com : Only copy images from this host} {--dry-run}')]
#[Description('Copy hot-linked gallery images (Cloudinary) into local uploads and point the galleries at them')]
class LocalizeImages extends Command
{
    private array $failed = [];

    public function handle(RemoteImageImporter $importer): int
    {
        $host = (string) $this->option('host');
        $matches = fn (?string $url) => is_string($url) && str_contains((string) parse_url(trim($url), PHP_URL_HOST), $host);
        $copied = 0;

        foreach ([RouteGalleryImage::class, ActionGalleryImage::class] as $model) {
            $rows = $model::whereNull('media_id')->get()->filter(fn ($row) => $matches($row->url));
            $this->line(class_basename($model).": {$rows->count()} to copy");
            foreach ($rows as $row) {
                if ($media = $this->copy($importer, $row->url)) {
                    $row->forceFill(['media_id' => $media->id])->save();
                    $copied++;
                }
            }
        }

        foreach (Organization::withTrashed()->get() as $organization) {
            $gallery = is_array($organization->gallery) ? $organization->gallery : [];
            $changed = false;
            foreach ($gallery as $i => $item) {
                if (! is_numeric($item) && $matches($item) && ($media = $this->copy($importer, $item))) {
                    $gallery[$i] = $media->id;
                    $changed = true;
                    $copied++;
                }
            }
            if ($changed && ! $this->option('dry-run')) {
                $organization->forceFill(['gallery' => array_values($gallery)])->saveQuietly();
            }
        }

        $this->info(($this->option('dry-run') ? '[dry run] ' : '')."Copied {$copied} images.");
        foreach ($this->failed as $url => $reason) {
            $this->warn("Skipped {$url}: {$reason}");
        }

        return self::SUCCESS;
    }

    private function copy(RemoteImageImporter $importer, string $url): ?Media
    {
        if ($this->option('dry-run')) {
            $this->line("  would copy {$url}");

            return null;
        }
        try {
            return $importer->import($url);
        } catch (RuntimeException $e) {
            $this->failed[$url] = $e->getMessage();

            return null;
        }
    }
}
