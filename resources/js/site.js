import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import arMap from './site/map';

Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.data('arMap', arMap);

// Login / register modals; any [data-account-trigger] opens login for guests
Alpine.store('auth', {
    view: null,
    open(view = 'login') {
        this.view = view;
        document.body.classList.add('ar-auth-open');
    },
    close() {
        this.view = null;
        document.body.classList.remove('ar-auth-open');
    },
});

window.Alpine = Alpine;
Alpine.start();
import './site/mobile-entry';
import './site/routes';
import './site/ecosystem';
import './site/dashboard';
import './site/conditions';
import './rich-text';
import './site/safety';
import './site/hikes';
import './site/offline';
import './site/embed-code';
import './site/discovery';
