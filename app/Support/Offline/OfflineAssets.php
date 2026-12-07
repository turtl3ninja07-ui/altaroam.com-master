<?php

namespace App\Support\Offline;

/**
 * Built CSS/JS/font files a public page needs to render offline: the site
 * entries with all their static and dynamic imports (MapLibre, its worker and
 * CSS) plus the self-hosted fonts. Read from the Vite manifests.
 */
class OfflineAssets
{
    private const ENTRIES = ['resources/css/site.css', 'resources/css/ecosystem.css', 'resources/js/site.js'];

    /** @return list<string> absolute-path URLs (/build/assets/...) */
    public static function urls(): array
    {
        $build = public_path('build');
        $manifest = self::json($build.'/manifest.json');
        if (! $manifest) {
            return [];
        }

        $files = [];
        $visit = function (string $key) use (&$visit, &$files, $manifest) {
            $chunk = $manifest[$key] ?? null;
            if (! $chunk || isset($files[$chunk['file']])) {
                return;
            }
            $files[$chunk['file']] = true;
            foreach ([...($chunk['css'] ?? []), ...($chunk['assets'] ?? [])] as $file) {
                $files[$file] = true;
            }
            foreach ([...($chunk['imports'] ?? []), ...($chunk['dynamicImports'] ?? [])] as $import) {
                $visit($import);
            }
        };
        foreach (self::ENTRIES as $entry) {
            $visit($entry);
        }
        // CSS imported dynamically from JS (maplibre-gl.css) is its own manifest entry
        foreach ($manifest as $key => $chunk) {
            if (str_contains($key, 'maplibre-gl')) {
                $files[$chunk['file']] = true;
            }
        }
        // Self-hosted fonts (laravel-vite-plugin fonts): the stylesheet + woff2 files
        if ($fonts = self::json($build.'/fonts-manifest.json')) {
            if ($style = $fonts['style']['file'] ?? null) {
                $files[$style] = true;
            }
            foreach ((array) ($fonts['style']['familyStyles'] ?? []) as $css) {
                preg_match_all('#/build/(assets/[^"\')\s]+\.woff2)#', (string) $css, $m);
                foreach ($m[1] as $file) {
                    $files[$file] = true;
                }
            }
        }

        return collect(array_keys($files))
            ->reject(fn ($file) => str_contains($file, 'editor') || str_ends_with($file, '.woff'))
            ->map(fn ($file) => '/build/'.ltrim($file, '/'))
            ->values()->all();
    }

    /** Changes with every deploy (new Vite build), so the service worker updates. */
    public static function buildVersion(): string
    {
        $file = public_path('build/manifest.json');

        return is_file($file) ? substr(md5_file($file), 0, 12) : 'dev';
    }

    private static function json(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }
}
