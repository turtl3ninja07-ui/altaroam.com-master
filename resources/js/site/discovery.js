/**
 * Discovery & planning (Alpine components):
 *   arNearby(config)       /nearby — geolocation or a point picked on the map, radius, results + map
 *   arTripPlanner(config)  /trips/plan — days of routes/refuges, totals, draft in localStorage, save/share
 * Both drive the shared map (map.js) through the window "ar-map-load" event.
 */
const loadMap = (id, detail) => window.dispatchEvent(new CustomEvent('ar-map-load', { detail: { id, ...detail } }));
const locale = () => (document.documentElement.lang || 'el').slice(0, 2);
const fmtKm = (km) => (km < 1 ? `${Math.round(km * 1000)} m` : `${km.toLocaleString(locale(), { maximumFractionDigits: 1 })} km`);

const nearby = (config) => ({
    radius: config.radius,
    point: null,
    busy: false,
    loaded: false,
    status: '',
    routes: [],
    refuges: [],
    water: [],

    init() {
        window.addEventListener('ar-map-pick', (e) => {
            if (e.detail?.id === 'nearby') this.setPoint(e.detail.lat, e.detail.lng);
        });
        // Shared links: /nearby?lat=..&lng=..
        const params = new URLSearchParams(window.location.search);
        const lat = parseFloat(params.get('lat'));
        const lng = parseFloat(params.get('lng'));
        if (Number.isFinite(lat) && Number.isFinite(lng)) this.setPoint(lat, lng);
    },

    km: (value) => (value == null ? '' : fmtKm(value)),

    locate() {
        if (!navigator.geolocation) {
            this.status = config.labels.unsupported;
            return;
        }
        this.busy = true;
        this.status = config.labels.locating;
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                this.busy = false;
                this.setPoint(pos.coords.latitude, pos.coords.longitude);
            },
            (err) => {
                this.busy = false;
                this.status = err.code === err.PERMISSION_DENIED ? config.labels.denied : config.labels.error;
            },
            { enableHighAccuracy: false, timeout: 15000, maximumAge: 300000 },
        );
    },

    setPoint(lat, lng) {
        this.point = { lat: Math.round(lat * 1e5) / 1e5, lng: Math.round(lng * 1e5) / 1e5 };
        const url = new URL(window.location.href);
        url.searchParams.set('lat', this.point.lat);
        url.searchParams.set('lng', this.point.lng);
        window.history.replaceState(null, '', url);
        this.refresh();
    },

    async refresh() {
        if (!this.point) return;
        this.busy = true;
        try {
            const query = new URLSearchParams({ lat: this.point.lat, lng: this.point.lng, radius: this.radius });
            const response = await fetch(`${config.endpoint}?${query}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            this.routes = data.routes;
            this.refuges = data.refuges;
            this.water = data.water;
            this.loaded = true;
            this.status = '';
            loadMap('nearby', { data: data.geojson });
        } catch (e) {
            this.status = config.labels.error;
        } finally {
            this.busy = false;
        }
    },
});

const COLORS = ['#ff6b00', '#45a7ff', '#7ed957', '#a36cff', '#ffd23f', '#ff4f8b', '#2ec4b6'];

const planner = (config) => ({
    storageKey: 'altaroam.trip-draft.v1',
    title: '',
    notes: '',
    startsOn: '',
    days: [[]],
    activeDay: 0,
    query: '',
    results: { routes: [], refuges: [] },
    searching: false,
    searched: false,
    drag: null,
    saving: false,
    status: '',
    savedUrl: '',
    token: null,

    init() {
        const initial = config.initial;
        if (initial) {
            this.token = initial.token;
            this.title = initial.title;
            this.notes = initial.notes || '';
            this.startsOn = initial.starts_on || '';
            this.days = initial.days.length ? initial.days : [[]];
        } else {
            try {
                const saved = JSON.parse(localStorage.getItem(this.storageKey) || 'null');
                if (saved?.days?.length) {
                    this.title = saved.title || '';
                    this.notes = saved.notes || '';
                    this.startsOn = saved.startsOn || '';
                    this.days = saved.days;
                }
            } catch (e) { /* storage unavailable */ }
        }
        if (config.add) {
            this.add(config.add, this.days.length - 1);
            const url = new URL(window.location.href);
            url.searchParams.delete('add');
            window.history.replaceState(null, '', url);
        }
        this.$watch('days', () => this.changed());
        this.$watch('title', () => this.persist());
        this.$watch('notes', () => this.persist());
        this.$watch('startsOn', () => this.persist());
        this.search();
        // After the child map component has registered its "ar-map-load" listener
        setTimeout(() => this.refreshMap(), 0);
    },

    // ---- state --------------------------------------------------------------

    changed() {
        this.persist();
        clearTimeout(this.mapTimer);
        this.mapTimer = setTimeout(() => this.refreshMap(), 250);
    },

    persist() {
        if (this.token) return; // editing a saved trip: the server copy is the source
        try {
            localStorage.setItem(this.storageKey, JSON.stringify({ title: this.title, notes: this.notes, startsOn: this.startsOn, days: this.days }));
        } catch (e) { /* storage full or disabled */ }
    },

    add(item, day = this.activeDay) {
        const target = Math.min(Math.max(day, 0), this.days.length - 1);
        this.days[target].push({ ...item });
        this.status = config.labels.added.replace(':day', target + 1);
    },
    remove(d, i) {
        this.days[d].splice(i, 1);
    },
    move(d, i, dir) {
        const j = i + dir;
        if (j >= 0 && j < this.days[d].length) {
            const [item] = this.days[d].splice(i, 1);
            this.days[d].splice(j, 0, item);
        } else if (dir < 0 && d > 0) {
            this.days[d - 1].push(this.days[d].splice(i, 1)[0]);
        } else if (dir > 0 && d < this.days.length - 1) {
            this.days[d + 1].unshift(this.days[d].splice(i, 1)[0]);
        }
    },
    dropOn(d, i) {
        if (!this.drag) return;
        const { d: fromDay, i: fromIndex } = this.drag;
        const [item] = this.days[fromDay].splice(fromIndex, 1);
        const index = fromDay === d && fromIndex < i ? i - 1 : i;
        this.days[d].splice(Math.min(index, this.days[d].length), 0, item);
        this.drag = null;
    },
    addDay() {
        this.days.push([]);
        this.activeDay = this.days.length - 1;
    },
    removeDay(d) {
        if (this.days.length === 1) return;
        this.days.splice(d, 1);
        this.activeDay = Math.min(this.activeDay, this.days.length - 1);
    },
    moveDay(d, dir) {
        const j = d + dir;
        if (j < 0 || j >= this.days.length) return;
        const [day] = this.days.splice(d, 1);
        this.days.splice(j, 0, day);
        this.activeDay = j;
    },
    clear() {
        if (!window.confirm(config.labels.confirm_clear)) return;
        this.days = [[]];
        this.title = '';
        this.notes = '';
        this.startsOn = '';
        this.activeDay = 0;
    },

    isEmpty() {
        return !this.days.some((day) => day.length);
    },
    hasRoutes() {
        return this.days.some((day) => day.some((item) => item.type === 'route'));
    },

    // ---- display ------------------------------------------------------------

    color: (d) => COLORS[d % COLORS.length],
    dayLabel(d) {
        const label = `${locale() === 'el' ? 'Ημέρα' : 'Day'} ${d + 1}`;
        if (!this.startsOn) return label;
        const date = new Date(`${this.startsOn}T12:00:00`);
        date.setDate(date.getDate() + d);
        return `${label} · ${date.toLocaleDateString(locale(), { weekday: 'short', day: 'numeric', month: 'short' })}`;
    },
    stats(item) {
        if (item.type === 'refuge') return [item.mountain, item.elevation_m ? `${item.elevation_m} m` : null].filter(Boolean).join(' · ');
        return [item.distance_km != null ? fmtKm(item.distance_km) : null, item.ascent_m != null ? `↗ ${item.ascent_m} m` : null, item.difficulty, item.duration].filter(Boolean).join(' · ');
    },
    totals(items) {
        return items.reduce((t, item) => ({ km: t.km + (item.distance_km || 0), up: t.up + (item.ascent_m || 0) }), { km: 0, up: 0 });
    },
    dayStats(d) {
        const t = this.totals(this.days[d]);
        return t.km ? `${fmtKm(t.km)} · ↗ ${t.up.toLocaleString(locale())} m` : '';
    },
    totalStats() {
        const t = this.totals(this.days.flat());
        const nights = this.days.flat().filter((i) => i.type === 'refuge').length;
        return [`${this.days.length} ${locale() === 'el' ? (this.days.length === 1 ? 'ημέρα' : 'ημέρες') : (this.days.length === 1 ? 'day' : 'days')}`, t.km ? fmtKm(t.km) : null, t.up ? `↗ ${t.up.toLocaleString(locale())} m` : null, nights ? `⌂ ${nights}` : null].filter(Boolean).join(' · ');
    },

    // ---- server ---------------------------------------------------------------

    draftQuery() {
        const params = new URLSearchParams();
        this.days.forEach((day) => params.append('d[]', day.map((i) => (i.type === 'route' ? 'r' : 'h') + i.id).join(',')));
        return params.toString();
    },
    refreshMap() {
        loadMap('plan', { url: `${config.mapUrl}?${this.draftQuery()}` });
    },
    gpxHref() {
        return `${config.gpxUrl}?${this.draftQuery()}&title=${encodeURIComponent(this.title || config.defaultTitle)}`;
    },

    async search() {
        this.searching = true;
        try {
            const response = await fetch(`${config.searchUrl}?q=${encodeURIComponent(this.query.trim())}`, { headers: { Accept: 'application/json' } });
            this.results = await response.json();
            this.searched = this.query.trim() !== '';
        } catch (e) {
            this.results = { routes: [], refuges: [] };
        } finally {
            this.searching = false;
        }
    },

    async save() {
        if (!config.loggedIn || this.isEmpty()) return;
        this.saving = true;
        this.status = '';
        const body = {
            title: this.title.trim() || config.defaultTitle,
            notes: this.notes || null,
            starts_on: this.startsOn || null,
            days: this.days.map((day) => day.map((i) => ({ type: i.type, id: i.id }))),
        };
        try {
            const url = this.token ? config.updateUrl : config.storeUrl;
            const response = await fetch(url, {
                method: this.token ? 'PUT' : 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                body: JSON.stringify(body),
            });
            if (!response.ok) throw new Error(response.status);
            const data = await response.json();
            this.savedUrl = data.url;
            this.status = config.labels.saved;
            if (!this.token) {
                try { localStorage.removeItem(this.storageKey); } catch (e) { /* ignore */ }
                window.location.href = data.url;
            }
        } catch (e) {
            this.status = config.labels.save_error;
        } finally {
            this.saving = false;
        }
    },
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('arNearby', nearby);
    window.Alpine.data('arTripPlanner', planner);
    // Copy-to-clipboard buttons: <button x-data="arCopy('url')" @click="copy()">
    window.Alpine.data('arCopy', copy);
});

const copy = (text) => ({
    copied: false,
    async copy() {
        try {
            await navigator.clipboard.writeText(text);
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 2000);
        } catch (e) {
            window.prompt('', text);
        }
    },
});
