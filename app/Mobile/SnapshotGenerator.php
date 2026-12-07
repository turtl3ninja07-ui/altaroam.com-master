<?php

namespace App\Mobile;

use App\Mobile\Payloads\ContentPayload;
use App\Mobile\Payloads\RoutePayload;
use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Writes the static feeds the PWA reads first:
 * uploads/altaroam-mobile/{routes,content}.{json,js} (legacy altaroam_mobile_api_write_snapshot).
 */
class SnapshotGenerator
{
    public const FILE_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

    private static bool $queued = false;

    /** {items, page, per_page, total, total_pages, generated_at, site, feed_version} */
    public function routesData(): array
    {
        $routes = RoutePayload::query()->published()->orderByDesc('updated_at')->orderByDesc('id')->get();
        $items = RoutePayload::many($routes);

        return [
            'items' => $items,
            'page' => 1,
            'per_page' => count($items),
            'total' => count($items),
            'total_pages' => 1,
            'generated_at' => gmdate(DATE_ATOM),
            'site' => Urls::home(),
            'feed_version' => config('mobile.version'),
        ];
    }

    /** {refuges, guides, actions, organizations, generated_at, site, feed_version} */
    public function contentData(): array
    {
        ContentPayload::flush();
        $latest = fn ($query) => $query->where('status', 'published')->orderByDesc('updated_at')->orderByDesc('id')->get();

        return [
            'refuges' => $latest(Refuge::query()->with('region'))->map(fn ($r) => ContentPayload::refuge($r))->values()->all(),
            'guides' => $latest(Guide::query()->with('sections'))->map(fn ($g) => ContentPayload::guide($g))->values()->all(),
            'actions' => $latest(Action::query()->with(['gallery', 'categories']))->map(fn ($a) => ContentPayload::action($a))->values()->all(),
            'organizations' => $latest(Organization::query()->where(fn ($q) => $q->whereIn('dashboard_status', ['', 'published'])->orWhereNull('dashboard_status')))
                ->map(fn ($o) => ContentPayload::organization($o))->values()->all(),
            'generated_at' => gmdate(DATE_ATOM),
            'site' => Urls::home(),
            'feed_version' => config('mobile.version'),
        ];
    }

    public static function encodeFile(array $data): string
    {
        return MobileResponse::withLegacyFloats(fn () => json_encode($data, self::FILE_FLAGS | JSON_THROW_ON_ERROR));
    }

    /** Regenerate all four files. Returns false when a write failed. */
    public function write(): bool
    {
        Urls::flush();
        $disk = Storage::disk('uploads');
        $dir = trim((string) config('mobile.snapshot_dir'), '/');
        $disk->makeDirectory($dir);

        $routes = self::encodeFile($this->routesData());
        $content = self::encodeFile($this->contentData());

        return $this->atomic($disk, "{$dir}/routes.json", $routes)
            && $this->atomic($disk, "{$dir}/routes.js", 'window.__ALTAROAM_MOBILE_ROUTES__ = '.$routes.';')
            && $this->atomic($disk, "{$dir}/content.json", $content)
            && $this->atomic($disk, "{$dir}/content.js", 'window.__ALTAROAM_MOBILE_CONTENT__ = '.$content.';')
            && $this->atomic($disk, "{$dir}/.htaccess", self::htaccess());
    }

    /** Apache headers for the feeds (nginx/Herd must send the same, see the mobile README). */
    public static function htaccess(): string
    {
        return "<IfModule mod_headers.c>\n"
            ."<FilesMatch \"^(routes|content)\\.(json|js)$\">\n"
            ."Header always set Access-Control-Allow-Origin \"*\"\n"
            ."Header always set Cache-Control \"no-store, no-cache, must-revalidate, max-age=0\"\n"
            ."Header always set Pragma \"no-cache\"\n"
            ."Header always set Expires \"0\"\n"
            ."</FilesMatch>\n"
            ."</IfModule>\n";
    }

    private function atomic($disk, string $path, string $contents): bool
    {
        // Local disk: write a .tmp next to the file then rename, so readers never see a partial feed
        if (method_exists($disk, 'path')) {
            $target = $disk->path($path);
            $tmp = $target.'.tmp';
            if (@file_put_contents($tmp, $contents, LOCK_EX) === false) {
                return false;
            }
            if (! @rename($tmp, $target)) {
                @unlink($tmp);

                return false;
            }

            return true;
        }

        return $disk->put($path, $contents);
    }

    public static function exists(string $file): bool
    {
        return Storage::disk('uploads')->exists(trim((string) config('mobile.snapshot_dir'), '/').'/'.$file);
    }

    /**
     * Debounced regeneration after the response (or at the end of a console
     * command): many saves in one request produce a single rebuild.
     */
    public static function queue(): void
    {
        if (self::$queued || ! config('mobile.auto_snapshot')) {
            return;
        }
        self::$queued = true;
        app()->terminating(function () {
            self::$queued = false;
            try {
                (new self)->write();
            } catch (Throwable $e) {
                Log::warning('Mobile snapshot regeneration failed: '.$e->getMessage());
            }
        });
    }
}
