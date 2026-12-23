<?php

use Illuminate\Support\Facades\Route;

/*
| Old WordPress upload URLs (search engines, shared links, and the PWA, which
| hard-codes the routes/content snapshot URLs) → 301 to /storage/uploads.
| Loaded without the web group, so the site gate and sessions don't apply.
*/
Route::get('wp-content/uploads/{path}', fn (string $path) => redirect('/storage/uploads/'.$path, 301)
    ->header('Access-Control-Allow-Origin', '*'))
    ->where('path', '[^?#]+\.[A-Za-z0-9]+')
    ->name('legacy.uploads');

/*
| The retired PWA at /app. Phones that installed it still run its service worker, which
| would keep showing the cached app when offline: this one deletes its caches, unregisters
| itself and opens the site. Everything else under /app goes to the homepage.
*/
Route::get('app/sw.js', fn () => response(<<<'JS'
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter((key) => key.startsWith('altaroam-mobile-app-')).map((key) => caches.delete(key)));
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    await self.registration.unregister();
    await Promise.all(windows.filter((client) => new URL(client.url).pathname.startsWith('/app')).map((client) => client.navigate('/').catch(() => {})));
})()));
JS, 200, ['Content-Type' => 'text/javascript; charset=UTF-8', 'Cache-Control' => 'no-cache']))->name('legacy.app.sw');

Route::get('app/{path?}', fn () => redirect('/', 301))->where('path', '.*')->name('legacy.app');
