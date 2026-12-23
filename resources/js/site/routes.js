// Routes archive (load more) and single route (scroll-spy, gallery lightbox, copy link).
// Replaces the inline vanilla scripts of core modules 012 and 083.

document.addEventListener('alpine:init', () => {
    /**
     * /diadromes/ "Δες περισσότερες διαδρομές →": fetches the next page of cards
     * (same URL + ?partial=1&page=n, current filters kept) and APPENDS them.
     */
    window.Alpine.data('routesLoadMore', (config) => ({
        page: config.page,
        hasMore: config.hasMore,
        loading: false,
        label: config.labels.more,

        async load() {
            if (this.loading || !this.hasMore) return;
            this.loading = true;
            this.label = config.labels.loading;

            const url = new URL(config.url, window.location.origin);
            url.searchParams.set('partial', '1');
            url.searchParams.set('page', String(this.page + 1));
            url.searchParams.delete('route_limit');

            try {
                const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok) throw new Error(String(response.status));
                const data = await response.json();
                if (!data.html || !data.html.trim()) {
                    this.label = config.labels.none;
                    this.hasMore = false;
                    return;
                }
                this.$refs.grid.insertAdjacentHTML('beforeend', data.html);
                this.page = data.page;
                this.hasMore = data.has_more;
                this.label = config.labels.more;
            } catch (e) {
                this.label = config.labels.error;
            } finally {
                this.loading = false;
            }
        },
    }));

    /** Multi-day stages: one stage map open at a time, without moving the page under the visitor. */
    window.Alpine.data('stageMaps', () => ({
        open: null,

        toggle(stage, button) {
            const top = button.getBoundingClientRect().top;
            this.open = this.open === stage ? null : stage;
            // Closing a map higher up pulls the page: keep the pressed button where it was
            this.$nextTick(() => window.scrollBy({ top: button.getBoundingClientRect().top - top, behavior: 'instant' }));
        },
    }));

    /** Single route: nav scroll-spy, lightbox over the gallery images, copy-link button. */
    window.Alpine.data('singleRoute', (config) => ({
        images: config.images || [],
        current: '',
        lightbox: false,
        index: 0,
        copied: false,

        init() {
            const sections = Array.from(this.$root.querySelectorAll('.ar-v3-section[id], #gallery'));
            const spy = () => {
                let current = '';
                sections.forEach((section) => {
                    if (section.getBoundingClientRect().top <= 180) current = section.id;
                });
                this.current = current;
            };
            window.addEventListener('scroll', spy, { passive: true });
            spy();
        },

        open(index) {
            if (!this.images.length) return;
            this.show(index);
            this.lightbox = true;
            document.body.style.overflow = 'hidden';
        },

        close() {
            this.lightbox = false;
            document.body.style.overflow = '';
        },

        show(index) {
            const count = this.images.length;
            this.index = ((index % count) + count) % count;
        },

        keydown(event) {
            if (!this.lightbox) return;
            if (event.key === 'Escape') this.close();
            if (event.key === 'ArrowRight') this.show(this.index + 1);
            if (event.key === 'ArrowLeft') this.show(this.index - 1);
        },

        async copy(url) {
            try {
                await navigator.clipboard.writeText(url);
            } catch (e) {
                const field = document.createElement('textarea');
                field.value = url;
                document.body.appendChild(field);
                field.select();
                document.execCommand('copy');
                field.remove();
            }
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 1800);
        },
    }));
});
