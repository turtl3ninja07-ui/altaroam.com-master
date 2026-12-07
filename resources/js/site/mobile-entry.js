// Homepage mobile welcome / PWA install overlay (legacy plugin altaroam-mobile-entry 2.0.0).
// Markup: resources/views/components/site/home/mobile-entry.blade.php

// Chromium may fire beforeinstallprompt before Alpine boots: keep it until the component asks.
let deferredPrompt = null;
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt = event;
    window.dispatchEvent(new CustomEvent('altaroam:install-ready'));
});

const isMobile = () => window.matchMedia('(max-width: 768px)').matches || /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
const isIOS = () => /iPhone|iPad|iPod/i.test(navigator.userAgent);
const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

const storage = {
    get(key) {
        try { return window.localStorage.getItem(key); } catch (e) { return null; }
    },
    set(key, value) {
        try { window.localStorage.setItem(key, value); } catch (e) { /* private mode */ }
    },
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('mobileEntry', (config) => ({
        visible: false,
        ready: false,
        iosHelp: false,
        neverShow: false,
        status: '',
        label: config.labels.install,

        init() {
            if (deferredPrompt) this.installReady();
            window.addEventListener('altaroam:install-ready', () => this.installReady());
            window.addEventListener('appinstalled', () => {
                deferredPrompt = null;
                storage.set(config.dismissKey, '1');
                this.close();
            });

            if (isMobile() && !isStandalone() && storage.get(config.dismissKey) !== '1') {
                this.show();
            }
        },

        installReady() {
            this.ready = true;
            this.label = config.labels.install;
            this.status = '';
        },

        rememberChoice() {
            if (this.neverShow) storage.set(config.dismissKey, '1');
        },

        show() {
            this.visible = true;
            document.documentElement.classList.add('ar-entry-open');
            document.body.classList.add('ar-entry-open');
        },

        close() {
            this.visible = false;
            document.documentElement.classList.remove('ar-entry-open');
            document.body.classList.remove('ar-entry-open');
        },

        async install() {
            this.rememberChoice();

            if (isIOS()) {
                this.iosHelp = true;
                return;
            }

            if (deferredPrompt) {
                const promptEvent = deferredPrompt;
                deferredPrompt = null;
                this.ready = false;
                try {
                    await promptEvent.prompt();
                    const choice = await promptEvent.userChoice;
                    if (!choice || choice.outcome !== 'accepted') this.status = config.labels.dismissed;
                } catch (e) {
                    this.status = config.labels.failed;
                }
                return;
            }

            // Chrome may delay beforeinstallprompt until its engagement criteria are met.
            // Deliberately no redirect to the app URL here (same as the legacy plugin).
            this.status = config.labels.not_ready;
            this.label = config.labels.preparing;
        },

        continueToSite() {
            this.rememberChoice();
            this.close();
        },
    }));
});
