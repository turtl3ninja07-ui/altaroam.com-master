// Community: save (heart) buttons, region follow buttons and the route page "Recent hikes"
// section (log form toggle, photo count check, photo lightbox fed by the list and the map layer).
// The forms also work without JS (plain POST + redirect).

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

/** POST a small form as JSON; returns the decoded body or throws. */
async function postForm(form) {
    const response = await fetch(form.action, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
        body: new FormData(form),
        credentials: 'same-origin',
    });
    if (!response.ok) throw new Error(String(response.status));
    return response.json();
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('arSave', (config) => ({
        saved: Boolean(config.saved),
        busy: false,
        labels: config.labels || {},

        async toggle() {
            if (this.busy) return;
            this.busy = true;
            const previous = this.saved;
            this.saved = !previous;
            await this.$nextTick();
            try {
                const data = await postForm(this.$root);
                this.saved = Boolean(data.saved);
            } catch (e) {
                this.saved = previous;
            } finally {
                this.busy = false;
            }
        },
    }));

    window.Alpine.data('arFollow', (config) => ({
        following: Boolean(config.following),
        busy: false,
        labels: config.labels || {},

        async toggle() {
            if (this.busy) return;
            this.busy = true;
            const previous = this.following;
            this.following = !previous;
            await this.$nextTick();
            try {
                const data = await postForm(this.$root);
                this.following = Boolean(data.following);
            } catch (e) {
                this.following = previous;
            } finally {
                this.busy = false;
            }
        },
    }));

    window.Alpine.data('arHikes', (config) => ({
        photos: config.photos || [],
        formOpen: Boolean(config.formOpen),
        tooMany: false,
        lightbox: false,
        index: 0,

        get current() {
            return this.photos[this.index] || null;
        },

        openForm() {
            this.formOpen = true;
            this.$nextTick(() => this.$refs.hikeForm?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        },

        checkPhotos(event) {
            this.tooMany = (event.target.files?.length || 0) > 6;
        },

        /** From the list thumbnails and the map photo layer (event detail may carry src/caption). */
        openId(id, detail = {}) {
            let index = this.photos.findIndex((p) => p.id === Number(id));
            if (index === -1 && detail.src) {
                this.photos.push({ id: Number(id), src: detail.src, caption: detail.caption || '' });
                index = this.photos.length - 1;
            }
            if (index === -1) return;
            this.index = index;
            this.lightbox = true;
            document.body.style.overflow = 'hidden';
        },

        step(delta) {
            const count = this.photos.length;
            if (!count) return;
            this.index = (this.index + delta + count) % count;
        },

        close() {
            if (!this.lightbox) return;
            this.lightbox = false;
            document.body.style.overflow = '';
        },
    }));
});

/**
 * km along a track ([[km, lat, lng], …]) of the point nearest to lat/lng: projects
 * onto each segment in a local flat approximation (fine at hiking-route scale).
 */
export function kmAlongTrack(track, lat, lng) {
    if (!track.length) return null;
    const kx = 111.32 * Math.cos((lat * Math.PI) / 180);
    const ky = 110.57;
    let best = { d: Infinity, km: track[0][0] };
    for (let i = 1; i < track.length; i++) {
        const [k0, la0, lo0] = track[i - 1];
        const [k1, la1, lo1] = track[i];
        const ax = (lo0 - lng) * kx, ay = (la0 - lat) * ky;
        const bx = (lo1 - lng) * kx, by = (la1 - lat) * ky;
        const dx = bx - ax, dy = by - ay;
        const len2 = dx * dx + dy * dy;
        const t = len2 > 0 ? Math.min(1, Math.max(0, -(ax * dx + ay * dy) / len2)) : 0;
        const px = ax + t * dx, py = ay + t * dy;
        const d = px * px + py * py;
        if (d < best.d) best = { d, km: k0 + (k1 - k0) * t };
    }
    return best.km;
}

document.addEventListener('alpine:init', () => {
    // Contributor Hub hike edit: "Choose on map" under a photo, then a click on the
    // route map fills that photo's "kilometre from the start" input.
    window.Alpine.data('arHikePlace', (track) => ({
        selected: null,

        init() {
            this.onPick = (event) => {
                if (event.detail?.id !== 'hike-place' || this.selected === null) return;
                const km = kmAlongTrack(track || [], event.detail.lat, event.detail.lng);
                const input = document.getElementById(`place-${this.selected}`);
                if (km !== null && input) {
                    input.value = Math.max(0, km).toFixed(1);
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.closest('.ar-hike-edit-photo')?.classList.add('is-placed');
                }
                this.selected = null;
            };
            window.addEventListener('ar-map-pick', this.onPick);
        },

        destroy() {
            window.removeEventListener('ar-map-pick', this.onPick);
        },

        choose(id) {
            this.selected = this.selected === id ? null : id;
            if (this.selected !== null) this.$root.querySelector('.ar-hike-place-map')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        },
    }));
});
