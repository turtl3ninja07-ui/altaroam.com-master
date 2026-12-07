/**
 * "Save for offline" on route pages + "My offline routes" (/offline).
 *
 * Saving fetches /routes/{slug}/offline.json (OfflineController@manifest) and stores, in one Cache Storage
 * cache per route ("ar-offline-v1:{locale}:{slug}"): the page HTML, built CSS/JS/fonts, map.json, the GPX,
 * photos, and the OpenFreeMap vector tiles + Terrarium DEM tiles covering the track's bounding box
 * (zoom ~9–15, capped). The service worker (/sw.js, resources/js/sw/sw.js) serves them when offline.
 * Metadata for the list lives in each cache under META_KEY.
 */
const PREFIX = 'ar-offline-v1:';
const META_KEY = '/__offline/meta.json';
const CONCURRENCY = 6;
// Rough averages for the estimate (bytes): OpenFreeMap vector tile, Terrarium PNG, page assets, one photo
const AVG = { vector: 30_000, dem: 80_000, assets: 1_600_000, image: 250_000 };
const GLYPH_RANGES = ['0-255', '256-511', '768-1023', '7936-8191', '8192-8447']; // Latin, Greek, punctuation

export const offlineSupported = () => typeof window !== 'undefined' && window.isSecureContext && 'serviceWorker' in navigator && 'caches' in window;

export async function registerServiceWorker() {
    if (!offlineSupported()) return null;
    try {
        return await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    } catch (e) {
        console.warn('[offline] service worker', e);
        return null;
    }
}

/** If a worker was registered earlier (a route was saved), keep it up to date on visits. */
export async function ensureServiceWorker() {
    if (!offlineSupported()) return;
    const registration = await navigator.serviceWorker.getRegistration('/');
    if (registration?.active?.scriptURL?.endsWith('/sw.js')) registration.update().catch(() => {});
}

export function formatBytes(bytes) {
    if (!bytes) return '0 MB';
    if (bytes < 1_000_000) return `${Math.max(1, Math.round(bytes / 1000))} KB`;
    return `${(bytes / 1_000_000).toFixed(bytes < 10_000_000 ? 1 : 0)} MB`;
}

// --- Tile maths (Web Mercator, XYZ) ---------------------------------------------------------------

const lngToX = (lng, z) => Math.floor(((lng + 180) / 360) * 2 ** z);
const latToY = (lat, z) => {
    const r = (Math.max(-85.0511, Math.min(85.0511, lat)) * Math.PI) / 180;
    return Math.floor(((1 - Math.log(Math.tan(r) + 1 / Math.cos(r)) / Math.PI) / 2) * 2 ** z);
};

/** Track bbox plus a margin (15 % or ~1 km), so the area around the route works too. */
function padBbox([w, s, e, n]) {
    const dx = Math.max((e - w) * 0.15, 0.012);
    const dy = Math.max((n - s) * 0.15, 0.009);
    return [w - dx, s - dy, e + dx, n + dy];
}

/** Tiles covering the bbox; at overview zooms one extra ring, since the tilted 3D camera sees past the track. */
function tileUrls(template, bbox, z) {
    const [w, s, e, n] = bbox;
    const max = 2 ** z - 1;
    const ring = z <= 12 ? 1 : 0;
    const clamp = (v) => Math.max(0, Math.min(max, v));
    const urls = [];
    for (let x = clamp(lngToX(w, z) - ring); x <= clamp(lngToX(e, z) + ring); x++) {
        for (let y = clamp(latToY(n, z) - ring); y <= clamp(latToY(s, z) + ring); y++) {
            urls.push(template.replace('{z}', z).replace('{x}', x).replace('{y}', y));
        }
    }
    return urls;
}

const json = async (url) => {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error(`${url}: HTTP ${response.status}`);
    return response.json();
};

/**
 * Which tile/style URLs to cache: every vector source of the map style (via its TileJSON) and the DEM, zoom
 * min_zoom…max_zoom over the padded bbox. Over the cap, the highest zoom levels are dropped (DEM first).
 */
export async function planTiles(manifest) {
    const t = manifest.tiles;
    const bbox = padBbox(manifest.bbox);
    const extras = new Set([t.style]);
    const style = await json(t.style);
    const groups = [];

    for (const source of Object.values(style.sources || {})) {
        if (source.type !== 'vector') continue;
        let tilejson = source;
        if (source.url) {
            extras.add(source.url);
            tilejson = await json(source.url);
        }
        if (!tilejson.tiles?.length) continue;
        const top = Math.min(t.max_zoom, tilejson.maxzoom ?? t.max_zoom);
        groups.push({ kind: 'vector', template: tilejson.tiles[0], min: Math.max(t.min_zoom, tilejson.minzoom ?? 0), top });
    }
    groups.push({ kind: 'dem', template: t.dem, min: t.min_zoom, top: t.dem_max_zoom });

    // Glyphs for every font stack the style uses (+ the route labels), Latin + Greek ranges
    if (style.glyphs) {
        const stacks = new Set(['Noto Sans Bold']);
        (style.layers || []).forEach((layer) => {
            const font = layer.layout?.['text-font'];
            if (Array.isArray(font) && font.every((f) => typeof f === 'string')) stacks.add(font.join(','));
        });
        stacks.forEach((stack) => GLYPH_RANGES.forEach((range) => extras.add(style.glyphs.replace('{fontstack}', stack).replace('{range}', range))));
    }
    // Sprites (1x and 2x)
    const sprites = typeof style.sprite === 'string' ? [style.sprite] : (style.sprite || []).map((s) => s.url);
    sprites.forEach((base) => ['', '@2x'].forEach((r) => ['.json', '.png'].forEach((ext) => extras.add(`${base}${r}${ext}`))));

    const count = (g) => {
        let n = 0;
        for (let z = g.min; z <= g.top; z++) n += tileUrls(g.template, bbox, z).length;
        return n;
    };
    let capped = false;
    let total = groups.reduce((sum, g) => sum + count(g), 0);
    while (total > t.max_tiles) {
        const candidates = groups.filter((g) => g.top > Math.max(g.min, 12));
        if (!candidates.length) break;
        const g = candidates.sort((a, b) => b.top - a.top || (a.kind === 'dem' ? -1 : 1))[0];
        g.top -= 1;
        capped = true;
        total = groups.reduce((sum, x) => sum + count(x), 0);
    }

    const tiles = [];
    const counts = { vector: 0, dem: 0 };
    groups.forEach((g) => {
        for (let z = g.min; z <= g.top; z++) {
            const urls = tileUrls(g.template, bbox, z);
            counts[g.kind] += urls.length;
            tiles.push(...urls);
        }
    });

    return {
        tiles,
        extras: [...extras],
        counts,
        capped,
        estimate: counts.vector * AVG.vector + counts.dem * AVG.dem + AVG.assets + (manifest.images?.length || 0) * AVG.image,
    };
}

/** Same-origin URLs the page actually loaded (built assets, design images), besides the manifest's list. */
function loadedAssets() {
    return performance.getEntriesByType('resource')
        .map((e) => e.name)
        .filter((u) => {
            try {
                const url = new URL(u);
                return url.origin === location.origin && /^\/(build|images)\//.test(url.pathname);
            } catch (e) {
                return false;
            }
        });
}

const sameOrigin = (u) => {
    try {
        return new URL(u, location.href).origin === location.origin;
    } catch (e) {
        return false;
    }
};

const fill = (text, values) => Object.entries(values).reduce((s, [k, v]) => s.replace(`__${k.toUpperCase()}__`, v), text);

document.addEventListener('alpine:init', () => {
    /** Route page button + dialog. */
    window.Alpine.data('arOffline', (config) => {
        let manifest = null;
        let abort = null;

        return {
            config,
            labels: config.labels,
            supported: offlineSupported(),
            saved: false,
            open: false,
            state: 'idle', // idle | estimating | ready | downloading | done | error | removed
            plan: null,
            percent: 0,
            bytes: 0,
            failedCount: 0,

            async init() {
                if (!this.supported) return;
                this.saved = await caches.has(config.cache);
                ensureServiceWorker();
            },

            async openPanel() {
                this.open = true;
                if (this.state === 'downloading') return;
                this.state = 'estimating';
                try {
                    manifest = manifest || await json(config.manifest);
                    this.plan = manifest.bbox ? await planTiles(manifest) : { tiles: [], extras: [], counts: { vector: 0, dem: 0 }, capped: false, estimate: AVG.assets };
                    this.state = 'ready';
                } catch (e) {
                    console.error('[offline]', e);
                    this.state = 'error';
                }
            },

            close() {
                this.open = false;
            },

            estimateText() {
                return fill(this.labels.estimate, { tiles: (this.plan.counts.vector + this.plan.counts.dem).toLocaleString(), size: formatBytes(this.plan.estimate) });
            },
            progressText() {
                return `${fill(this.labels.downloading, { percent: this.percent })} · ${formatBytes(this.bytes)}`;
            },
            doneText() {
                return `${this.labels.done} ${fill(this.labels.downloaded, { size: formatBytes(this.bytes) })}`;
            },
            partialText() {
                return fill(this.labels.partial, { count: this.failedCount });
            },

            async download() {
                if (!manifest || !this.plan) return this.openPanel();
                this.state = 'downloading';
                this.percent = 0;
                this.bytes = 0;
                this.failedCount = 0;
                abort = new AbortController();
                const wasSaved = this.saved;

                try {
                    await registerServiceWorker();
                    navigator.storage?.persist?.().catch(() => {});
                    // A fresh copy: stale tiles of an older map build would never be used again
                    if (wasSaved) await caches.delete(config.cache);
                    const cache = await caches.open(config.cache);

                    const essential = [manifest.page, location.href.split('#')[0], manifest.map].filter(Boolean);
                    const local = [...new Set([
                        ...essential, manifest.gpx, manifest.offline_page, ...(manifest.images || []), ...(manifest.assets || []), ...loadedAssets(),
                    ].filter((u) => u && sameOrigin(u)).map((u) => new URL(u, location.href).href))];
                    const remote = [...this.plan.extras, ...this.plan.tiles];
                    const jobs = [...local.map((url) => ({ url, local: true })), ...remote.map((url) => ({ url, local: false }))];
                    let done = 0;
                    let essentialFailed = false;

                    const worker = async () => {
                        while (jobs.length && !abort.signal.aborted) {
                            const job = jobs.shift();
                            try {
                                const response = await fetch(job.url, {
                                    mode: job.local ? 'same-origin' : 'cors',
                                    credentials: job.local ? 'same-origin' : 'omit',
                                    signal: abort.signal,
                                });
                                if (!response.ok || response.redirected) throw new Error(`HTTP ${response.status}`);
                                const blob = await response.clone().blob();
                                this.bytes += blob.size;
                                await cache.put(job.url, response);
                            } catch (e) {
                                if (abort.signal.aborted) return;
                                if (essential.some((u) => new URL(u, location.href).href === job.url)) essentialFailed = true;
                                this.failedCount += 1;
                            }
                            done += 1;
                            this.percent = Math.floor((done / (local.length + remote.length)) * 100);
                        }
                    };
                    await Promise.all(Array.from({ length: CONCURRENCY }, worker));

                    if (abort.signal.aborted) {
                        await caches.delete(config.cache);
                        this.saved = false;
                        this.state = 'ready';
                        return;
                    }
                    if (essentialFailed) throw new Error('essential resource failed');

                    await cache.put(META_KEY, new Response(JSON.stringify({
                        cache: config.cache,
                        slug: manifest.slug,
                        locale: manifest.locale,
                        title: manifest.title,
                        url: manifest.page,
                        image: manifest.image,
                        bytes: this.bytes,
                        tiles: this.plan.tiles.length,
                        savedAt: new Date().toISOString(),
                        updatedAt: manifest.updated_at,
                    }), { headers: { 'Content-Type': 'application/json' } }));
                    this.saved = true;
                    this.percent = 100;
                    this.state = 'done';
                } catch (e) {
                    console.error('[offline]', e);
                    if (!wasSaved) await caches.delete(config.cache).catch(() => {});
                    this.saved = await caches.has(config.cache);
                    this.state = 'error';
                }
            },

            cancel() {
                abort?.abort();
            },

            async remove() {
                await caches.delete(config.cache);
                this.saved = false;
                this.state = 'removed';
            },
        };
    });

    /** /offline: the routes saved on this device. */
    window.Alpine.data('arOfflineList', (config) => ({
        supported: offlineSupported(),
        online: navigator.onLine,
        loaded: false,
        items: [],
        storageText: '',

        async init() {
            window.addEventListener('online', () => { this.online = true; });
            window.addEventListener('offline', () => { this.online = false; });
            if (!this.supported) return;
            // Visiting this page installs the worker, so the page itself is available offline
            registerServiceWorker();
            await this.load();
        },

        async load() {
            const items = [];
            for (const key of await caches.keys()) {
                if (!key.startsWith(PREFIX)) continue;
                const meta = await (await caches.open(key)).match(META_KEY);
                if (meta) items.push({ ...(await meta.json()), cache: key });
            }
            this.items = items.sort((a, b) => (b.savedAt || '').localeCompare(a.savedAt || ''));
            this.loaded = true;
            if (navigator.storage?.estimate) {
                const { usage, quota } = await navigator.storage.estimate();
                if (quota) this.storageText = fill(config.labels.storage, { used: formatBytes(usage), quota: formatBytes(quota) });
            }
        },

        savedOn(item) {
            const date = item.savedAt ? new Date(item.savedAt).toLocaleDateString(config.locale === 'el' ? 'el-GR' : 'en-GB', { day: 'numeric', month: 'long', year: 'numeric' }) : '';
            return fill(config.labels.savedOn, { date });
        },

        formatBytes,

        async remove(item) {
            await caches.delete(item.cache);
            await this.load();
        },
    }));
});
