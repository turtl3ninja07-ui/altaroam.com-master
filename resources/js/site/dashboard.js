// Contributor Hub + EcoSystem Dashboard (Alpine ports of the legacy inline dashboard scripts)
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content
    || document.querySelector('input[name="_token"]')?.value || '';

async function postForm(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body,
        credentials: 'same-origin',
    });
    let json = {};
    try { json = await response.json(); } catch (e) { /* non-JSON error page */ }
    if (!response.ok) {
        const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
        const error = new Error(first || json.message || 'error');
        error.payload = json;
        throw error;
    }
    return json;
}

async function uploadImages(url, files, onEach, onError) {
    for (const file of files) {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { onError?.(file); continue; }
        const body = new FormData();
        body.append('image', file);
        try {
            onEach(await postForm(url, body));
        } catch (e) {
            onError?.(file, e);
        }
    }
}

const move = (list, index, delta) => {
    const target = index + delta;
    if (target < 0 || target >= list.length) return;
    const [item] = list.splice(index, 1);
    list.splice(target, 0, item);
};

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // My Routes: client-side title search (legacy data-route-title)
    Alpine.data('arRouteList', (initial = '') => ({
        q: initial,
        visible: 1,
        init() {
            this.$watch('q', () => this.apply());
            this.$nextTick(() => this.apply());
        },
        apply() {
            const q = this.q.toLowerCase().trim();
            let visible = 0;
            this.$root.querySelectorAll('[data-route-title]').forEach((card) => {
                const show = !q || card.dataset.routeTitle.includes(q);
                card.hidden = !show;
                if (show) visible++;
            });
            this.visible = visible;
        },
    }));

    // Add / Edit route form
    Alpine.data('arRouteForm', (config) => ({
        tab: 'basics',
        routeId: config.routeId || null,
        saveState: '',
        savedAt: '',
        dirty: false,
        timer: null,
        activity: config.activity || 'hiking',
        activityOpen: false,
        source: config.source || 'community',
        format: config.format || 'single',
        gallery: config.gallery || [],
        uploading: 0,
        stages: config.stages || [],
        timeline: config.timeline || [],
        certifications: config.certifications || [],
        wikiUrl: '',
        wikiState: '',
        wikiMessage: '',
        init() {
            const form = this.$root.tagName === 'FORM' ? this.$root : this.$root.querySelector('form');
            this.form = form;
            form.addEventListener('input', (e) => this.schedule(e));
            form.addEventListener('change', (e) => this.schedule(e));
            this.interval = setInterval(() => { if (this.dirty) this.autosave(); }, 15000);
            form.addEventListener('submit', () => { clearTimeout(this.timer); clearInterval(this.interval); this.dirty = false; });
            this.$watch('gallery', () => this.schedule());
            this.$watch('activity', () => this.schedule());
        },
        destroy() { clearInterval(this.interval); clearTimeout(this.timer); },
        schedule(e) {
            if (e?.target?.type === 'file') return;
            this.dirty = true;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.autosave(), 1200);
        },
        payload() {
            const data = new FormData(this.form);
            ['_method', 'featured_image', 'gpx_file', 'remove_featured', 'autosave_route_id'].forEach((k) => data.delete(k));
            for (const [key, value] of data.entries()) {
                if (value instanceof File) data.delete(key);
            }
            const empty = [...data.entries()].every(([k, v]) => ['_token', 'gallery_present', 'stages_present', 'authority_present', 'activity', 'format', 'source', 'trail_status', 'trail_condition', 'trail_marking'].includes(k) || String(v).trim() === '');
            if (empty) return null;
            if (this.routeId) data.set('route_id', this.routeId);
            return data;
        },
        async autosave() {
            const data = this.payload();
            if (!data) return;
            this.dirty = false;
            this.saveState = 'saving';
            try {
                const json = await postForm(config.autosaveUrl, data);
                this.routeId = json.route_id;
                this.savedAt = json.time;
                this.saveState = 'saved';
            } catch (e) {
                this.saveState = 'error';
                this.dirty = true;
            }
        },
        pickActivity(slug) { this.activity = slug; this.activityOpen = false; },
        // Gallery
        async addImages(event) {
            const files = [...event.target.files];
            event.target.value = '';
            const room = config.maxGallery - this.gallery.length;
            this.uploading += Math.min(files.length, Math.max(room, 0));
            await uploadImages(config.mediaUrl, files.slice(0, Math.max(room, 0)), (json) => {
                this.gallery.push({ key: json.key, url: json.url });
                this.uploading--;
            }, () => { this.uploading--; alert(config.messages.imageError); });
        },
        removeImage(index) { this.gallery.splice(index, 1); },
        moveImage(index, delta) { move(this.gallery, index, delta); },
        // Multi-day stages
        addStage() {
            const last = this.stages[this.stages.length - 1];
            this.stages.push({ id: null, day: last && last.day ? Number(last.day) + 1 : this.stages.length + 1, title: '', start: '', finish: '', distance_km: '', ascent_m: '', difficulty: '', description: '', attention: '', gpx_url: '', source_url: '', linked_route_id: '' });
            this.schedule();
        },
        removeStage(index) { this.stages.splice(index, 1); this.schedule(); },
        moveStage(index, delta) { move(this.stages, index, delta); this.schedule(); },
        async uploadStageGpx(stage, event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file) return;
            stage.gpxUploading = true;
            stage.gpxError = '';
            const body = new FormData();
            body.append('gpx', file);
            try {
                const json = await postForm(config.stageGpxUrl, body);
                stage.gpx_url = json.url;
                if (!stage.distance_km && json.distance_km) stage.distance_km = json.distance_km;
                this.$nextTick(() => this.schedule());
            } catch (e) {
                stage.gpxError = e.payload?.errors ? e.message : config.messages.gpxError;
            } finally {
                stage.gpxUploading = false;
            }
        },
        // Trail Passport repeaters
        addTimeline() { this.timeline.push({ date: '', title: '', description: '', organization_id: '' }); },
        addCertification() { this.certifications.push({ title: '', issuer: '', date: '', url: '' }); },
        // Wikiloc import
        async importWikiloc() {
            if (!this.wikiUrl.trim()) return;
            this.wikiState = 'loading';
            this.wikiMessage = config.messages.wikiLoading;
            const body = new FormData();
            body.append('url', this.wikiUrl.trim());
            try {
                const json = await postForm(config.wikilocUrl, body);
                this.fill(json.data);
                this.wikiState = 'success';
                this.wikiMessage = json.message;
            } catch (e) {
                this.wikiState = 'error';
                this.wikiMessage = e.payload?.message || config.messages.wikiError;
            }
        },
        fill(data) {
            const set = (name, value, onlyEmpty = false) => {
                const el = this.form.elements[name];
                if (!el || value === undefined || value === null || value === '') return;
                if (onlyEmpty && el.value.trim() !== '') return;
                el.value = value;
                el.dispatchEvent(new Event('input', { bubbles: true }));
            };
            set('title', data.title, true);
            set('overview', data.overview, true);
            set('description', data.description);
            set('embed_map', data.embed_map);
            set('distance', data.distance);
            const elevation = [data.elevation, data.elevation_loss ? `-${String(data.elevation_loss).replace(/^[-+]/, '')}` : ''].filter(Boolean).join(', ');
            set('elevation', elevation);
            set('duration', data.duration);
            set('difficulty', data.difficulty);
            set('route_type', data.route_type);
            if (data.max_elevation) set('max_altitude_m', parseInt(data.max_elevation, 10));
        },
    }));

    // EcoSystem profile editor
    Alpine.data('ecoProfileForm', (config) => ({
        tab: config.tab || 'media',
        blocks: config.blocks || {},
        gallery: config.gallery || [],
        uploading: 0,
        title: config.title || '',
        slug: config.slug || '',
        init() {
            const hash = window.location.hash.replace('#', '');
            if (hash && config.tabs.includes(hash)) this.tab = hash;
        },
        slugPreview() {
            return (this.slug || this.title || 'test').toString().normalize('NFD').replace(/[̀-ͯ]/g, '')
                .toLowerCase().replace(/[^a-z0-9-]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '') || 'test';
        },
        blockJson(name) { return JSON.stringify(this.blocks[name] || []); },
        addItem(name) {
            const blank = {
                highlights: { icon: '✦', title: '', text: '', resources: [] },
                achievements: { icon: '🏆', title: '', text: '', resources: [] },
                projects: { title: '', type: 'Action', status: 'Active', text: '', url: '', image_url: '', resources: [] },
                timeline: { year: '', title: '', text: '', url: '', resources: [] },
            }[name];
            (this.blocks[name] ||= []).push(JSON.parse(JSON.stringify(blank)));
        },
        removeItem(name, index) { this.blocks[name].splice(index, 1); },
        moveItem(name, index, delta) { move(this.blocks[name], index, delta); },
        addResource(item) { (item.resources ||= []).push({ icon: '🔗', title: '', url: '' }); },
        async addImages(event) {
            const files = [...event.target.files];
            event.target.value = '';
            const room = Math.max(config.maxGallery - this.gallery.length, 0);
            this.uploading += Math.min(files.length, room);
            await uploadImages(config.mediaUrl, files.slice(0, room), (json) => {
                this.gallery.push({ key: json.key, url: json.url });
                this.uploading--;
            }, () => { this.uploading--; alert(config.messages.imageError); });
        },
        removeImage(index) { this.gallery.splice(index, 1); },
        moveImage(index, delta) { move(this.gallery, index, delta); },
        copy(text) { navigator.clipboard?.writeText(text); },
    }));
});
