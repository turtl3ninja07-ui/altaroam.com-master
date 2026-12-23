/*
 * AltaRoam website service worker (served by OfflineController@serviceWorker at /sw.js, scope "/").
 * SW_VERSION and CACHE_PREFIX are prepended by the server.
 *
 * Only serves what the user explicitly saved with "Save for offline" (resources/js/site/offline.js):
 * one Cache Storage cache per saved route, named CACHE_PREFIX + "{locale}:{slug}", holding the page,
 * its assets, map.json, GPX, photos and the OpenFreeMap + terrain tiles around the track.
 *
 *  - Navigations: network first; offline → the saved page, else the cached /offline page.
 *  - Map tiles, glyphs, sprites, built assets, uploads: from a saved route's cache when present
 *    (cache first), otherwise straight from the network. Nothing is cached implicitly.
 *  - The retired PWA path /app/ (its closing service worker), admin, dashboards and all APIs are never touched.
 */
/* global SW_VERSION, CACHE_PREFIX */
const SHELL_CACHE = `${CACHE_PREFIX}shell:${SW_VERSION}`;
const SHELL_PAGES = ['/offline', '/en/offline'];
const BYPASS = /^\/(app|admin|dashboard|wp-json|wp-admin|api|embed|gate|login|logout|register|sw\.js|livewire|up)(\/|$)/;
const NETWORK_TIMEOUT = 6000;

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(SHELL_CACHE);
        await Promise.all(SHELL_PAGES.map(async (path) => {
            try {
                const response = await fetch(path, { credentials: 'same-origin', cache: 'no-cache' });
                // Gated staging redirects to /gate: never store that as the offline page
                if (response.ok && !response.redirected) await cache.put(path, response);
            } catch (e) {
                // Offline during install: the page is cached on a later update
            }
        }));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        // Old shells only; saved routes stay until the user removes them
        const keys = await caches.keys();
        await Promise.all(keys.filter((k) => k.startsWith(`${CACHE_PREFIX}shell:`) && k !== SHELL_CACHE).map((k) => caches.delete(k)));
        await self.clients.claim();
    })());
});

/** First match in the caches this worker owns (saved routes + shell). */
async function matchSaved(request, options = {}) {
    const keys = await caches.keys();
    for (const key of keys) {
        if (!key.startsWith(CACHE_PREFIX)) continue;
        const cache = await caches.open(key);
        const hit = await cache.match(request, { ignoreVary: true, ...options });
        if (hit) return hit;
    }
    return undefined;
}

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), ms);
        promise.then((value) => { clearTimeout(timer); resolve(value); }, (error) => { clearTimeout(timer); reject(error); });
    });
}

async function cacheFirst(request) {
    const hit = await matchSaved(request);
    return hit || fetch(request);
}

/** Saved copy of a page/data URL; query strings are ignored except on "/" (GPX download links live there). */
async function savedCopy(request) {
    const exact = await matchSaved(request);
    if (exact || new URL(request.url).pathname === '/') return exact;
    return matchSaved(request, { ignoreSearch: true });
}

/** Network first; the saved copy only when the network fails, is too slow or errors. */
async function networkFirst(request) {
    const network = fetch(request);
    const saved = await savedCopy(request);
    if (!saved) return network;
    network.catch(() => {});
    try {
        const response = await withTimeout(network, NETWORK_TIMEOUT);
        return response.status >= 500 ? saved : response;
    } catch (error) {
        return saved;
    }
}

async function navigate(event) {
    const { request } = event;
    try {
        return await networkFirst(request);
    } catch (error) {
        const path = new URL(request.url).pathname;
        const fallback = await matchSaved(path.startsWith('/en/') || path === '/en' ? '/en/offline' : '/offline');
        return fallback || new Response('<!doctype html><meta charset="utf-8"><title>Offline</title><p>Offline.</p>', {
            status: 503, headers: { 'Content-Type': 'text/html; charset=UTF-8' },
        });
    }
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);

    if (url.origin === self.location.origin) {
        if (BYPASS.test(url.pathname) || url.pathname.startsWith('/__offline/')) return;
        if (request.mode === 'navigate') {
            event.respondWith(navigate(event));
        } else if (/^\/routes\/[^/]+\/map\.json$/.test(url.pathname)) {
            event.respondWith(networkFirst(request));
        } else if (/^\/(build|images|storage\/uploads)\//.test(url.pathname)) {
            event.respondWith(cacheFirst(request));
        }
        return;
    }

    // Map style + TileJSON can change (new OpenFreeMap planet build): network first; tiles, fonts, sprites: cache first
    if (url.hostname === 'tiles.openfreemap.org') {
        const versioned = /\.(pbf|png|webp|json)$/.test(url.pathname) && !url.pathname.startsWith('/styles/');
        event.respondWith(versioned ? cacheFirst(request) : networkFirst(request));
    } else if (url.hostname === 's3.amazonaws.com' && url.pathname.startsWith('/elevation-tiles-prod/')) {
        event.respondWith(cacheFirst(request));
    }
});
