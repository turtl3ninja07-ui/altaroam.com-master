/**
 * "Embed" button on route pages: options → <iframe> code for /embed/routes/{slug} with a live preview
 * (EmbedController; params lang, height, profile, theme).
 */
const MIN = 240;
const MAX = 1200;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('arEmbed', (config) => ({
        labels: config.labels,
        open: false,
        height: 480,
        lang: config.lang,
        theme: 'dark',
        profile: true,
        copied: false,
        previewSrc: '',
        timer: null,

        init() {
            // Debounced: typing a height should not reload the preview on every key
            this.$watch(() => [this.height, this.lang, this.theme, this.profile].join('|'), () => {
                clearTimeout(this.timer);
                this.timer = setTimeout(() => { this.previewSrc = this.src(); }, 400);
            });
        },

        show() {
            this.previewSrc = this.src();
            this.open = true;
        },

        clampedHeight() {
            const h = Number.parseInt(this.height, 10);
            return Number.isFinite(h) ? Math.min(MAX, Math.max(MIN, h)) : 480;
        },

        src() {
            const url = new URL(config.base);
            url.search = new URLSearchParams({ lang: this.lang, height: this.clampedHeight(), profile: this.profile ? 1 : 0, theme: this.theme }).toString();
            return url.href;
        },

        code() {
            const title = String(config.title).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            return `<iframe src="${this.src().replace(/&/g, '&amp;')}" width="100%" height="${this.clampedHeight()}" style="border:0;border-radius:16px;max-width:100%" loading="lazy" allowfullscreen title="${title} – AltaRoam"></iframe>`;
        },

        async copy() {
            try {
                await navigator.clipboard.writeText(this.code());
            } catch (e) {
                const area = document.getElementById('ar-oe-embed-code');
                area?.select();
                document.execCommand?.('copy');
            }
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 1800);
        },
    }));
});
