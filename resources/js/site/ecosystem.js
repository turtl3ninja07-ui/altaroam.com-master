// EcoSystem pages: Alpine port of AltaRoam-EcoSystem/assets/frontend.js
document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // Directory filters / sort (v1.7.0): cards stay server-rendered, Alpine toggles and reorders them
    Alpine.data('ecoDirectory', () => ({
        q: '', type: '', category: '', area: '', badge: '', sort: 'recent', visible: 0,
        init() {
            this.grid = this.$refs.grid;
            this.cards = Array.from(this.grid.querySelectorAll('.alt-eco-directory-card'));
            ['q', 'type', 'category', 'area', 'badge'].forEach((key) => this.$watch(key, () => this.apply()));
            this.$watch('sort', () => this.applySort());
            this.applySort();
        },
        has(value, token) {
            return !token || (` ${value || ''} `).includes(` ${token} `);
        },
        apply() {
            const q = this.q.toLowerCase().trim();
            let visible = 0;
            this.cards.forEach((card) => {
                const ok = (!q || (card.dataset.title || '').includes(q))
                    && this.has(card.dataset.type, this.type)
                    && this.has(card.dataset.category, this.category)
                    && this.has(card.dataset.area, this.area)
                    && this.has(card.dataset.badge, this.badge);
                card.classList.toggle('is-hidden', !ok);
                if (ok) visible++;
            });
            this.visible = visible;
        },
        applySort() {
            const num = (el, key) => parseInt(el.dataset[key] || '0', 10);
            this.cards.sort((x, y) => {
                if (this.sort === 'az') return (x.dataset.title || '').localeCompare(y.dataset.title || '', 'el');
                if (this.sort === 'actions') return num(y, 'actions') - num(x, 'actions');
                return num(y, 'date') - num(x, 'date');
            });
            this.cards.forEach((card) => this.grid.appendChild(card));
            this.apply();
        },
        reset() {
            Object.assign(this, { q: '', type: '', category: '', area: '', badge: '', sort: 'recent' });
            this.applySort();
        },
    }));

    // Stat count-up (900 ms)
    Alpine.data('ecoCount', (target) => ({
        init() {
            if (!target) return;
            let t0 = null;
            const tick = (ts) => {
                t0 ??= ts;
                const p = Math.min((ts - t0) / 900, 1);
                this.$el.textContent = Math.round(target * p);
                if (p < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        },
    }));

    // Gallery lightbox (v1.4.1 markup: .alt-eco-lightbox__*)
    Alpine.data('ecoGallery', (images) => ({
        images, current: 0, open: false,
        show(index) {
            this.current = index;
            this.open = true;
            document.body.classList.add('alt-eco-lightbox-open');
        },
        close() {
            this.open = false;
            document.body.classList.remove('alt-eco-lightbox-open');
        },
        prev() { this.current = (this.current - 1 + this.images.length) % this.images.length; },
        next() { this.current = (this.current + 1) % this.images.length; },
    }));

    // Timeline "open all / close all"
    Alpine.data('ecoTimeline', () => ({
        expanded: false,
        toggle() {
            this.expanded = !this.expanded;
            this.$root.querySelectorAll('details.alt-eco-timeline-item').forEach((d) => { d.open = this.expanded; });
        },
    }));

    // Join this profile: POST → pending organization_members row
    Alpine.data('ecoJoin', (url, messages) => ({
        open: false, sending: false, message: '', ok: false, state: null,
        show() {
            this.open = true;
            document.body.classList.add('alt-eco-join-open');
            setTimeout(() => this.$root.querySelector('.alt-eco-join-dialog select, .alt-eco-join-dialog button')?.focus(), 80);
        },
        close() {
            this.open = false;
            document.body.classList.remove('alt-eco-join-open');
        },
        async submit(form) {
            this.sending = true;
            this.message = '';
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const data = await response.json();
                if (data.login) {
                    this.close();
                    Alpine.store('auth').open('login');
                    return;
                }
                this.ok = !!data.ok;
                this.message = data.message || messages.error;
                if (data.ok) this.state = data.status;
            } catch (e) {
                this.ok = false;
                this.message = messages.error;
            } finally {
                this.sending = false;
            }
        },
    }));
});

// Scroll progress bar on single profiles (v1.3.2)
const updateProgress = () => {
    if (!document.body?.classList.contains('single-alt_ecosystem')) return;
    const height = document.documentElement.scrollHeight - window.innerHeight;
    const progress = height > 0 ? Math.min(100, Math.max(0, (window.scrollY / height) * 100)) : 0;
    document.documentElement.style.setProperty('--alt-eco-scroll', progress.toFixed(2));
};
window.addEventListener('scroll', updateProgress, { passive: true });
window.addEventListener('resize', updateProgress);
document.addEventListener('DOMContentLoaded', updateProgress);
