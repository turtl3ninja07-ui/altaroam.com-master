// "Share my hike" page (resources/views/safety/hike/show): copy / native share of the
// share link, and a live "overdue" flip when the expected return passes while the page is open.

document.addEventListener('alpine:init', () => {
    window.Alpine.data('arHikePlan', (config) => ({
        now: Date.now(),
        copied: false,
        canShare: typeof navigator !== 'undefined' && typeof navigator.share === 'function',

        init() {
            this.timer = window.setInterval(() => { this.now = Date.now(); }, 30000);
        },

        destroy() {
            window.clearInterval(this.timer);
        },

        get overdue() {
            if (config.finished) return false;
            const returnAt = Date.parse(config.returnAt);
            return !Number.isNaN(returnAt) && this.now > returnAt;
        },

        async copy() {
            try {
                await navigator.clipboard.writeText(config.shareUrl);
            } catch (e) {
                const input = this.$root.querySelector('.ar-hike-link input');
                if (input) {
                    input.select();
                    document.execCommand('copy');
                }
            }
            this.copied = true;
            window.setTimeout(() => { this.copied = false; }, 2500);
        },

        async share() {
            try {
                await navigator.share({ title: config.title, text: config.shareText, url: config.shareUrl });
            } catch (e) {
                // Cancelled by the user: nothing to do
            }
        },
    }));
});
