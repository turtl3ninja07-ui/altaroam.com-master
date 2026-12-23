/**
 * Shared map (same look as map.scan2order.gr): MapLibre GL + OpenFreeMap "liberty",
 * tilted 45° / -10° on desktop, flat on mobile. MapLibre is loaded lazily when the
 * map scrolls into view, so pages without a map never download it.
 *
 *   <div x-data="arMap({ url: '/routes/x/map.json' })">   GeoJSON from the server
 *   <div x-data="arMap({ markers: [{lat, lng, label, type}] })">
 *
 * Optional: `id` + window event `ar-map-load` {id, url|data} swaps the data in place;
 * `center` {lng, lat, zoom} shows the map even without features; `pick: true`
 * dispatches `ar-map-pick` {id, lat, lng} on map clicks. Track features may carry a `color`.
 */
const STYLE = 'https://tiles.openfreemap.org/styles/liberty';
const desktop = () => !window.matchMedia('(max-width: 1023px)').matches;
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Free global elevation tiles (Mapzen Terrarium on AWS Open Data) for hillshade + 3D terrain
const DEM = {
    type: 'raster-dem',
    tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'],
    encoding: 'terrarium',
    tileSize: 256,
    maxzoom: 15,
    attribution: '<a href="https://github.com/tilezen/joerd/blob/master/docs/attribution.md" target="_blank" rel="noopener">Terrain: Mapzen / AWS</a>',
};

// Classic OpenStreetMap look (config.osm, stage maps): plain raster tiles, flat camera, no terrain
const OSM_STYLE = {
    version: 8,
    glyphs: 'https://tiles.openfreemap.org/fonts/{fontstack}/{range}.pbf',
    sources: {
        osm: {
            type: 'raster',
            tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
            tileSize: 256,
            maxzoom: 19,
            attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
        },
    },
    layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
};

const COLORS = { track: '#ff6b00', casing: '#0b1d2a', context: '#44525e', start: '#22c55e', end: '#ef4444', water: '#0ea5e9', poi: '#0b1d2a', refuge: '#ff6b00', me: '#7c3aed' };

export default (config = {}) => {
    // The MapLibre instance must stay out of Alpine's reactive proxy (it breaks MapLibre internals)
    let map = null;

    let marker = null;

    let lib = null;

    // Latest data handed to reload() while the map was still being created
    let latest = null;

    let observer = null;

    let destroyed = false;

    const camera = () => (desktop() && !config.osm ? { pitch: 45, bearing: -10 } : { pitch: 0, bearing: 0 });

    // Stage maps are narrow: keep the track clear of the buttons on the right
    const padding = () => {
        const edge = desktop() ? 56 : 28;
        return config.osm ? { top: edge, bottom: edge, left: edge, right: edge + 40 } : edge;
    };

    return {
        failed: false,
        loading: false,
        // Elevation profile [km, m, lng, lat] + derived chart data
        profile: [],
        chart: { area: '', line: '', min: 0, max: 0, km: 0, ascent: 0 },
        hover: null,

        /** For debugging / tests: window inspection without exposing it to Alpine. */
        mapInstance() {
            return map;
        },

        init() {
            if (config.id) {
                window.addEventListener('ar-map-load', (e) => {
                    if (e.detail?.id === config.id) this.reload(e.detail);
                });
            }
            observer = new IntersectionObserver((entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    observer.disconnect();
                    if (!map && !this.loading) this.load();
                }
            }, { rootMargin: '200px' });
            observer.observe(this.$el);
        },

        /** Alpine calls this when the element goes away (stage maps): free the WebGL context. */
        destroy() {
            destroyed = true;
            observer?.disconnect();
            map?.remove();
            map = null;
        },

        async load(preloaded = null) {
            this.loading = true;
            try {
                // MapLibre 6 is ESM-only (module namespace, no default export). Its worker URL is resolved at
                // runtime, which Vite can't follow, so hand it the bundled worker explicitly.
                const [maplibregl, , worker] = await Promise.all([
                    import('maplibre-gl'),
                    import('maplibre-gl/dist/maplibre-gl.css'),
                    import('maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url'),
                ]);
                if (maplibregl.getWorkerUrl?.() !== worker.default) {
                    maplibregl.setWorkerUrl(worker.default);
                }
                const data = preloaded || (config.url ? await (await fetch(config.url, { headers: { Accept: 'application/json' } })).json() : this.markersToGeojson(config.markers || []));
                if (destroyed) return; // closed while loading
                this.buildChart(data.profile || []);
                if (!data.features?.length && !config.center) {
                    this.failed = true;
                    return;
                }
                this.failed = false;
                lib = maplibregl;

                const bounds = new maplibregl.LngLatBounds();
                // The faint whole-route line ("context") must not zoom the map out
                data.features.filter((f) => f.properties?.kind !== 'context').forEach((f) => this.coordinates(f).forEach((c) => bounds.extend(c)));
                const empty = !data.features.length;
                const single = !empty && data.features.length === 1 && data.features[0].geometry.type === 'Point';

                map = new maplibregl.Map({
                    container: this.$refs.canvas,
                    style: config.osm ? OSM_STYLE : STYLE,
                    ...camera(),
                    ...(empty ? { center: [config.center.lng, config.center.lat], zoom: config.center.zoom ?? 6 }
                        : single ? { center: bounds.getCenter(), zoom: config.zoom ?? 13 } : { bounds, fitBoundsOptions: { padding: padding(), ...camera() } }),
                    attributionControl: { compact: true },
                    cooperativeGestures: true,
                });
                // Compass shows the heading (click = back to north); orbit slowly circles the route
                map.addControl(new maplibregl.NavigationControl({ showCompass: true, visualizePitch: true }), 'bottom-right');
                if (!reducedMotion && !config.osm) {
                    map.addControl(this.orbitControl(config.labels?.rotate || 'Rotate'), 'bottom-right');
                }
                map.addControl(new maplibregl.GeolocateControl({ trackUserLocation: false }), 'bottom-right');
                map.on('load', () => {
                    this.addLayers(maplibregl, latest || data);
                    this.addPhotos(maplibregl);
                    // The container can still change size while the page settles (mobile): fit again once loaded
                    map.resize();
                    if (config.pick) {
                        map.on('click', (e) => {
                            // A click on a marker opens its popup instead of picking a new point
                            const layers = ['ar-water', 'ar-poi', 'ar-refuge', 'ar-start', 'ar-end', 'ar-me'].filter((l) => map.getLayer(l));
                            if (map.queryRenderedFeatures(e.point, { layers }).length) return;
                            window.dispatchEvent(new CustomEvent('ar-map-pick', { detail: { id: config.id, lat: e.lngLat.lat, lng: e.lngLat.lng } }));
                        });
                        map.getCanvas().style.cursor = 'crosshair';
                    }
                    if (!single && !empty) {
                        map.fitBounds(bounds, { padding: padding(), ...camera(), duration: 0 });
                    }
                });
            } catch (e) {
                console.error('[map]', e);
                this.failed = true;
            } finally {
                this.loading = false;
            }
        },

        /** Swap the map data in place ({url} or {data}); creates the map if it is not there yet. */
        async reload(detail) {
            const data = detail.data || await (await fetch(detail.url, { headers: { Accept: 'application/json' } })).json();
            latest = data;
            if (!map) {
                if (!this.loading) await this.load(data);
                return;
            }
            this.buildChart(data.profile || []);
            if (!map.getSource('ar')) return; // still loading: the 'load' handler uses `latest`
            map.getSource('ar').setData(data);
            const coords = (data.features || []).flatMap((f) => this.coordinates(f));
            if (coords.length === 1) {
                map.easeTo({ center: coords[0], zoom: Math.max(map.getZoom(), config.zoom ?? 11) });
            } else if (coords.length > 1) {
                const bounds = coords.reduce((b, c) => b.extend(c), new lib.LngLatBounds(coords[0], coords[0]));
                map.fitBounds(bounds, { padding: padding(), ...camera(), maxZoom: 14 });
            }
        },

        addLayers(maplibregl, data) {
            if (!config.osm) this.addTerrain();
            marker = new maplibregl.Marker({ element: Object.assign(document.createElement('div'), { className: 'ar-map-hover-dot' }) });
            map.addSource('ar', { type: 'geojson', data });

            map.addLayer({ id: 'ar-context', type: 'line', source: 'ar', filter: ['==', ['get', 'kind'], 'context'],
                layout: { 'line-join': 'round', 'line-cap': 'round' }, paint: { 'line-color': COLORS.context, 'line-width': 4, 'line-opacity': 0.75 } });
            map.addLayer({ id: 'ar-track-casing', type: 'line', source: 'ar', filter: ['==', ['get', 'kind'], 'track'],
                layout: { 'line-join': 'round', 'line-cap': 'round' }, paint: { 'line-color': COLORS.casing, 'line-width': 7, 'line-opacity': 0.55 } });
            map.addLayer({ id: 'ar-track', type: 'line', source: 'ar', filter: ['==', ['get', 'kind'], 'track'],
                layout: { 'line-join': 'round', 'line-cap': 'round' }, paint: { 'line-color': ['coalesce', ['get', 'color'], COLORS.track], 'line-width': 4 } });

            const point = (id, kind, color, radius) => map.addLayer({ id, type: 'circle', source: 'ar', filter: ['==', ['get', 'kind'], kind],
                paint: { 'circle-color': color, 'circle-radius': radius, 'circle-stroke-width': 3, 'circle-stroke-color': 'rgba(255,255,255,0.92)' } });
            point('ar-water', 'water', COLORS.water, 6);
            point('ar-poi', 'poi', COLORS.poi, 5);
            point('ar-refuge', 'refuge', COLORS.refuge, 9);
            point('ar-start', 'start', COLORS.start, 8);
            point('ar-end', 'end', COLORS.end, 8);
            point('ar-me', 'me', COLORS.me, 9);

            map.addLayer({ id: 'ar-labels', type: 'symbol', source: 'ar', filter: ['all', ['has', 'label'], ['!=', ['get', 'kind'], 'track']],
                layout: { 'text-field': ['get', 'label'], 'text-font': ['Noto Sans Bold'], 'text-size': 12, 'text-offset': [0, 1.3], 'text-anchor': 'top', 'text-optional': true },
                paint: { 'text-color': '#0b1d2a', 'text-halo-color': 'rgba(255,255,255,0.95)', 'text-halo-width': 1.6 } });

            const popup = new maplibregl.Popup({ closeButton: false, offset: 12 });
            ['ar-water', 'ar-poi', 'ar-refuge', 'ar-start', 'ar-end', 'ar-me'].forEach((layer) => {
                map.on('click', layer, (e) => {
                    const p = e.features[0].properties;
                    if (!p.popup) return;
                    popup.setLngLat(e.lngLat).setHTML(p.popup).addTo(map);
                });
                map.on('mouseenter', layer, () => { map.getCanvas().style.cursor = 'pointer'; });
                map.on('mouseleave', layer, () => { map.getCanvas().style.cursor = ''; });
            });
        },

        /**
         * Community photo layer (config.photosUrl → GeoJSON points with thumb/src/caption): thumbnail
         * markers + a toggle control. A click dispatches window "ar-photo-open" {id} for the page lightbox.
         */
        async addPhotos(maplibregl) {
            if (!config.photosUrl) return;
            let data;
            try {
                const response = await fetch(config.photosUrl, { headers: { Accept: 'application/json' } });
                if (!response.ok) return;
                data = await response.json();
            } catch (e) {
                return;
            }
            const features = (data.features || []).filter((f) => f.geometry?.type === 'Point' && f.properties?.thumb);
            if (!features.length) return;

            const markers = features.map((f) => {
                const el = document.createElement('button');
                el.type = 'button';
                el.className = 'ar-map-photo';
                el.style.backgroundImage = `url("${String(f.properties.thumb).replace(/"/g, '%22')}")`;
                el.setAttribute('aria-label', f.properties.caption || config.labels?.photos || 'Photo');
                el.addEventListener('click', (event) => {
                    event.stopPropagation();
                    window.dispatchEvent(new CustomEvent('ar-photo-open', { detail: { id: f.properties.id, src: f.properties.src, caption: f.properties.caption } }));
                });
                return new maplibregl.Marker({ element: el }).setLngLat(f.geometry.coordinates).addTo(map);
            });

            let visible = true;
            const label = config.labels?.photos || 'Photos';
            map.addControl({
                onAdd: () => {
                    const container = document.createElement('div');
                    container.className = 'maplibregl-ctrl maplibregl-ctrl-group';
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ar-map-photos-toggle is-active';
                    button.title = label;
                    button.setAttribute('aria-label', label);
                    button.setAttribute('aria-pressed', 'true');
                    button.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5" fill="none" stroke="currentColor" stroke-width="2"/></svg>';
                    button.addEventListener('click', () => {
                        visible = !visible;
                        markers.forEach((m) => (visible ? m.addTo(map) : m.remove()));
                        button.classList.toggle('is-active', visible);
                        button.setAttribute('aria-pressed', String(visible));
                    });
                    container.appendChild(button);
                    return container;
                },
                onRemove: () => markers.forEach((m) => m.remove()),
            }, 'top-right');
        },

        addTerrain() {
            // Hillshade below the first label layer; real 3D terrain only with the tilted desktop camera
            map.addSource('ar-dem-hillshade', DEM);
            const firstSymbol = map.getStyle().layers.find((l) => l.type === 'symbol')?.id;
            map.addLayer({ id: 'ar-hillshade', type: 'hillshade', source: 'ar-dem-hillshade',
                paint: { 'hillshade-exaggeration': 0.45, 'hillshade-shadow-color': '#3d4b55', 'hillshade-highlight-color': '#ffffff', 'hillshade-accent-color': '#5c6e66' } }, firstSymbol);
            if (desktop()) {
                map.addSource('ar-dem-terrain', DEM);
                map.setTerrain({ source: 'ar-dem-terrain', exaggeration: 1.4 });
            }
        },

        /** MapLibre control: toggles a slow orbit around the current centre; any user input stops it. */
        orbitControl(label) {
            let frame = null;
            let button = null;
            const stop = () => {
                if (frame) cancelAnimationFrame(frame);
                frame = null;
                button?.classList.remove('is-active');
                button?.setAttribute('aria-pressed', 'false');
            };
            const spin = () => {
                map.setBearing(map.getBearing() + 0.12);
                frame = requestAnimationFrame(spin);
            };
            return {
                onAdd: () => {
                    const container = document.createElement('div');
                    container.className = 'maplibregl-ctrl maplibregl-ctrl-group';
                    button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'ar-map-orbit';
                    button.title = label;
                    button.setAttribute('aria-label', label);
                    button.setAttribute('aria-pressed', 'false');
                    button.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M20 12a8 8 0 1 1-2.34-5.66M20 4v4h-4"/></svg>';
                    button.addEventListener('click', () => {
                        if (frame) return stop();
                        button.classList.add('is-active');
                        button.setAttribute('aria-pressed', 'true');
                        spin();
                    });
                    ['mousedown', 'touchstart', 'wheel', 'keydown'].forEach((type) => map.getCanvasContainer().addEventListener(type, stop, { passive: true }));
                    container.appendChild(button);
                    return container;
                },
                onRemove: stop,
            };
        },

        buildChart(profile) {
            if (profile.length < 2) return;
            const elevations = profile.map((p) => p[1]);
            const min = Math.min(...elevations);
            const max = Math.max(...elevations);
            const km = profile[profile.length - 1][0];
            const span = Math.max(max - min, 50);
            const x = (d) => (d / km) * 1000;
            const y = (e) => 190 - ((e - min) / span) * 170;
            const line = profile.map((p, i) => `${i ? 'L' : 'M'}${x(p[0]).toFixed(1)},${y(p[1]).toFixed(1)}`).join('');
            let ascent = 0;
            for (let i = 1; i < elevations.length; i++) ascent += Math.max(0, elevations[i] - elevations[i - 1]);
            this.profile = profile;
            this.chart = { line, area: `${line}L1000,200L0,200Z`, min, max, km, ascent: Math.round(ascent) };
        },

        hoverAt(event) {
            if (!this.profile.length) return;
            const rect = event.currentTarget.getBoundingClientRect();
            const clientX = event.touches ? event.touches[0].clientX : event.clientX;
            const ratio = Math.min(1, Math.max(0, (clientX - rect.left) / rect.width));
            const target = ratio * this.chart.km;
            let lo = 0;
            let hi = this.profile.length - 1;
            while (hi - lo > 1) {
                const mid = (lo + hi) >> 1;
                if (this.profile[mid][0] < target) lo = mid; else hi = mid;
            }
            const point = target - this.profile[lo][0] < this.profile[hi][0] - target ? this.profile[lo] : this.profile[hi];
            const span = Math.max(this.chart.max - this.chart.min, 50);
            this.hover = { km: point[0], ele: point[1], left: (point[0] / this.chart.km) * 100, top: (1 - ((point[1] - this.chart.min) / span) * 0.85) * 100 };
            if (map && marker) marker.setLngLat([point[2], point[3]]).addTo(map);
        },

        hoverEnd() {
            this.hover = null;
            marker?.remove();
        },

        coordinates(feature) {
            const g = feature.geometry;
            if (g.type === 'Point') return [g.coordinates];
            if (g.type === 'LineString') return g.coordinates;
            if (g.type === 'MultiLineString') return g.coordinates.flat();
            return [];
        },

        markersToGeojson(markers) {
            return {
                type: 'FeatureCollection',
                features: markers.filter((m) => m.lat != null && m.lng != null).map((m) => ({
                    type: 'Feature',
                    geometry: { type: 'Point', coordinates: [Number(m.lng), Number(m.lat)] },
                    properties: { kind: m.type || 'refuge', label: m.label || null, popup: m.popup || null },
                })),
            };
        },
    };
};
