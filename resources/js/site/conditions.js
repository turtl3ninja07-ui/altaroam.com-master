// Live conditions cards (routes/partials/conditions, refuges/partials/conditions) and the
// web trail report form (routes/partials/report). Data: GET /conditions/{route|refuge}/{slug}.

document.addEventListener('alpine:init', () => {
    /**
     * Fetches the compact Open-Meteo payload of every point (route start + highest point,
     * or the refuge) after the page has rendered. Points that answer 204 / fail are hidden;
     * when none answers, the card stays hidden (state "empty"): the page never depends on it.
     */
    window.Alpine.data('arConditions', (config) => ({
        state: 'loading',
        data: null,
        active: 0,
        results: {},

        init() {
            const run = () => this.load();
            if ('requestIdleCallback' in window) window.requestIdleCallback(run, { timeout: 1500 });
            else window.setTimeout(run, 200);
        },

        async fetchPoint(point) {
            try {
                const response = await fetch(point.url, { headers: { Accept: 'application/json' } });
                if (response.status !== 200) return null;
                const data = await response.json();
                return data && data.current && Array.isArray(data.daily) ? data : null;
            } catch (e) {
                return null;
            }
        },

        async load() {
            const payloads = await Promise.all((config.points || []).map((point) => this.fetchPoint(point)));
            const results = {};
            payloads.forEach((data, i) => { if (data) results[i] = data; });
            this.results = results;
            const first = payloads.findIndex((data) => data);
            if (first === -1) {
                this.state = 'empty';
                return;
            }
            this.select(first);
            this.state = 'ready';
        },

        select(index) {
            if (!this.results[index]) return;
            this.active = index;
            this.data = this.results[index];
        },

        icon(group, isDay = true) {
            if (!isDay && group === 'clear') return config.icons.clear_night;
            if (!isDay && group === 'partly') return config.icons.partly_night;
            return config.icons[group] || config.icons.unknown;
        },

        label(code) {
            return config.codes[String(code)] || config.labels.unknown;
        },

        temp(value) {
            return value === null || value === undefined ? '–' : `${value}°`;
        },

        kmh(value) {
            return value === null || value === undefined ? '–' : config.labels.kmh.replace(':v', value);
        },

        metres(value) {
            if (value === null || value === undefined) return '–';
            return config.labels.metres.replace(':v', Number(value).toLocaleString(config.locale));
        },

        mm(value) {
            return value === null || value === undefined ? '–' : config.labels.mm.replace(':v', value);
        },

        windDir(deg) {
            if (deg === null || deg === undefined) return '';
            return config.labels.dirs[Math.round(deg / 45) % 8] || '';
        },

        day(date, index) {
            if (index === 0) return config.labels.today;
            const d = new Date(`${date}T12:00:00`);
            return Number.isNaN(d.getTime()) ? date : d.toLocaleDateString(config.locale, { weekday: 'short' });
        },

        get caution() {
            if (!this.data) return null;
            if (this.data.wind_caution === 'severe') return config.labels.caution_severe;
            if (this.data.wind_caution === 'strong') return config.labels.caution_strong;
            return null;
        },

        get storm() {
            if (!this.data || !this.data.storm_risk) return null;
            return this.data.storm_risk === 'likely' ? config.labels.storm_likely : config.labels.storm_possible;
        },

        /** Thunderstorms forecast at another point of the route (e.g. the summit) while this tab is clear. */
        get stormElsewhere() {
            const other = Object.entries(this.results).find(([i, data]) => Number(i) !== this.active && data.storm_risk);
            return other ? config.labels.storm_elsewhere.replace(':point', (config.points[Number(other[0])] || {}).label || '') : null;
        },
    }));

    /** Trail report form: open/close and optional "use my location" (Geolocation API). */
    window.Alpine.data('arTrailReport', (config) => ({
        open: config.open || false,
        lat: config.lat || '',
        lng: config.lng || '',
        locating: false,
        locationError: false,
        canLocate: 'geolocation' in navigator,

        locate() {
            if (!this.canLocate || this.locating) return;
            this.locating = true;
            this.locationError = false;
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.lat = pos.coords.latitude.toFixed(6);
                    this.lng = pos.coords.longitude.toFixed(6);
                    this.locating = false;
                },
                () => {
                    this.locationError = true;
                    this.locating = false;
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 },
            );
        },

        clearLocation() {
            this.lat = '';
            this.lng = '';
        },

        get locationText() {
            return config.labels.location_set.replace(':lat', this.lat).replace(':lng', this.lng);
        },
    }));
});
