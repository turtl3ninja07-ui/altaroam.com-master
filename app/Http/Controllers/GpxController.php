<?php

namespace App\Http\Controllers;

use App\Models\Route;
use App\Models\RouteGpxFile;
use App\Models\RouteStage;
use App\Support\Dashboard\Uploads;
use App\Support\Maps\RouteMap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Legacy GPX query-string endpoints, kept because live pages, the sitemap and
 * the PWA link to them:
 *
 *   ?altaroam_gpx={id}&object=&sha256=&bytes=[&download=1]  GPX-storage (R2) reference
 *   ?altaroam_mobile_gpx={id}                               PWA gpx_download_url
 *   ?ar_gpx_download={file}.gpx.txt                         core module 040 (route buttons)
 *   ?altaroam_download_gpx={file}                           core module 041
 *
 * Files live on the `uploads` disk at route_gpx_files.path. Only GPX files of
 * published routes are public; the route's author and moderators can fetch
 * the GPX of their unpublished routes.
 */
class GpxController extends Controller
{
    public function legacy(Request $request, string $key): Response
    {
        return match ($key) {
            'altaroam_gpx' => $this->reference($request),
            'altaroam_mobile_gpx' => $this->mobile($request),
            'ar_gpx_download', 'altaroam_download_gpx' => $this->byFileName($request, $key),
            default => $this->unavailable(),
        };
    }

    /** GPX-storage reference URL: object/sha256/bytes must match the stored reference. */
    private function reference(Request $request): Response
    {
        $route = $this->route($request->query('altaroam_gpx'));
        $gpx = $route?->gpx;
        $reference = $gpx ? self::parseReference($gpx->legacy_url) : null;

        if (! $route || ! $reference || ! $this->canAccess($request, $route)) {
            return $this->unavailable();
        }
        foreach (['object', 'sha256', 'bytes'] as $part) {
            if (! hash_equals($reference[$part], (string) $request->query($part, ''))) {
                return $this->unavailable();
            }
        }

        $body = $this->contents($gpx);
        if ($body === null || strlen($body) !== (int) $reference['bytes'] || ! hash_equals($reference['sha256'], hash('sha256', $body))) {
            return $this->unavailable(503);
        }

        return $this->send($body, "route-{$route->id}.gpx", $request->boolean('download'), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Vary' => 'Cookie',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** PWA download link: the route's GPX as {slug}.gpx (route-{id}.gpx for R2 references). */
    private function mobile(Request $request): Response
    {
        $route = $this->route($request->query('altaroam_mobile_gpx'));
        $gpx = $route?->gpx;

        if (! $route || ! $gpx || ! $this->canAccess($request, $route) || ($body = $this->contents($gpx)) === null) {
            return response('Το αρχείο GPX δεν βρέθηκε.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $name = self::parseReference($gpx->legacy_url) ? "route-{$route->id}.gpx" : rawurldecode($route->slug).'.gpx';

        return $this->send($body, $name, true, ['Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private']);
    }

    /** Legacy file-name links (?ar_gpx_download=x.gpx.txt). The name must belong to a route's GPX file. */
    private function byFileName(Request $request, string $key): Response
    {
        $file = self::cleanFileName((string) $request->query($key));
        if ($file === null) {
            return $this->unavailable(400, 'Invalid GPX file.');
        }

        $gpx = RouteGpxFile::query()
            ->where('path', $file)
            ->orWhere('path', 'like', '%/'.addcslashes($file, '%_\\'))
            ->get()
            ->first(fn (RouteGpxFile $row) => basename($row->path) === $file);

        $route = $gpx ? Route::find($gpx->route_id) : null;
        if (! $route || ! $this->canAccess($request, $route) || ($body = $this->contents($gpx)) === null) {
            return $this->unavailable(404, 'GPX file not found.');
        }

        return $this->send($body, self::downloadName($gpx), true, ['Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private']);
    }

    /** GPX uploaded for one stage: available when a route the visitor may see uses it. */
    public function stage(Request $request, string $token): Response
    {
        [$stage, $route, $body] = $this->stageFile($request, $token);
        if ($body === null) {
            return $this->unavailable(404, 'GPX file not found.');
        }

        $name = rawurldecode($route->slug).'-stage-'.($stage->day ?: $stage->position + 1).'.gpx';

        return $this->send($body, $name, true, ['Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private']);
    }

    /** GeoJSON of one stage for the map that opens inside its card. Same access rules as the file. */
    public function stageMap(Request $request, string $token): JsonResponse
    {
        [$stage, $route, $body] = $this->stageFile($request, $token);
        abort_if($body === null, 404);
        $data = RouteMap::stage($route, $stage, $body);

        return response()->json(['type' => 'FeatureCollection', 'features' => $data['features'], 'profile' => $data['profile']])
            ->header('Cache-Control', $route->status === 'published' ? 'public, max-age=300' : 'private, no-store');
    }

    /** @return array{0: ?RouteStage, 1: ?Route, 2: ?string} the stage, its route and the GPX body the visitor may see */
    private function stageFile(Request $request, string $token): array
    {
        $stages = RouteStage::query()->where('gpx_url', 'like', "%/gpx/stages/{$token}.gpx")->get();
        $routes = Route::query()->whereIn('id', $stages->pluck('route_id'))->get()->keyBy('id');
        $stage = $stages->first(fn (RouteStage $s) => ($route = $routes->get($s->route_id)) && $this->canAccess($request, $route));

        return $stage
            ? [$stage, $routes->get($stage->route_id), Storage::disk('local')->get(Uploads::stageGpxPath($token))]
            : [null, null, null];
    }

    /** A bare file name: no directories, traversal, control characters or odd extensions. */
    public static function cleanFileName(string $name): ?string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 255
            || preg_match('#[/\\\\\x00-\x1F\x7F]#', $name)
            || str_contains($name, '..') || str_starts_with($name, '.')
            || ! preg_match('/\.gpx(?:_?\.txt)?$/i', $name)) {
            return null;
        }

        return $name;
    }

    /** {route}/?altaroam_gpx={id}&object={hex64}&sha256={hex64}&bytes={n} → parts, or null. */
    public static function parseReference(?string $url): ?array
    {
        if (! $url || ! str_contains($url, 'altaroam_gpx=')) {
            return null;
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        if (! ctype_digit((string) ($q['altaroam_gpx'] ?? ''))
            || ! preg_match('/^[a-f0-9]{64}$/', (string) ($q['object'] ?? ''))
            || ! preg_match('/^[a-f0-9]{64}$/', (string) ($q['sha256'] ?? ''))
            || ! ctype_digit((string) ($q['bytes'] ?? ''))) {
            return null;
        }

        return ['id' => (int) $q['altaroam_gpx'], 'object' => $q['object'], 'sha256' => $q['sha256'], 'bytes' => (string) $q['bytes']];
    }

    /** Clean download name: the original upload name, without the .txt disguise. */
    public static function downloadName(RouteGpxFile $gpx): string
    {
        $name = $gpx->original_name ?: basename($gpx->path);
        $name = preg_replace('/(\.gpx)?_?\.txt$/i', '', $name);
        $name = preg_replace('/\.gpx$/i', '', $name);

        return trim(str_replace(['/', '\\', '"'], '', $name)) ?: 'route';
    }

    private function route(mixed $id): ?Route
    {
        return ctype_digit((string) $id) ? Route::with('gpx')->find((int) $id) : null;
    }

    private function canAccess(Request $request, Route $route): bool
    {
        if ($route->status === 'published') {
            return true;
        }
        $user = $request->user();

        return $user && ($user->id === $route->user_id || $user->canModerate());
    }

    private function contents(RouteGpxFile $gpx): ?string
    {
        return $gpx->contents();
    }

    private function send(string $body, string $name, bool $attachment, array $headers = []): Response
    {
        $name = str_ends_with(strtolower($name), '.gpx') ? $name : $name.'.gpx';
        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
        if (! preg_match('/[A-Za-z0-9]{3}.*\.gpx$/', $fallback)) {
            $fallback = 'route.gpx';
        }

        return response($body, 200, $headers + [
            'Content-Type' => 'application/gpx+xml; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition($attachment ? 'attachment' : 'inline', $name, $fallback),
            'Content-Length' => (string) strlen($body),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function unavailable(int $status = 404, string $message = 'GPX unavailable.'): Response
    {
        return response($message, $status, ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }
}
