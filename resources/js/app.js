// Admin panel bundle (/admin): Alpine.js + small reusable widgets.
import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';
import collapse from '@alpinejs/collapse';
import './rich-text';

Alpine.plugin(focus);
Alpine.plugin(collapse);

// Flash toasts: server flashes are pushed on load, JS code can call $store.toasts.push('…').
Alpine.store('toasts', {
    items: [],
    seq: 0,
    push(message, type = 'success', timeout = 4500) {
        const id = ++this.seq;
        this.items.push({ id, message, type });
        if (timeout) setTimeout(() => this.dismiss(id), timeout);
    },
    dismiss(id) {
        this.items = this.items.filter((t) => t.id !== id);
    },
});

// Confirm dialog for destructive actions. Usage on a <form>:
//   x-data @submit.prevent="$store.confirm.ask($el, 'Διαγραφή;')"
Alpine.store('confirm', {
    open: false,
    message: '',
    form: null,
    ask(form, message) {
        this.form = form;
        this.message = message || 'Είσαι σίγουρος;';
        this.open = true;
    },
    accept() {
        const form = this.form;
        this.open = false;
        this.form = null;
        if (form) form.submit();
    },
    cancel() {
        this.open = false;
        this.form = null;
    },
});

// Generic repeater (stages, timeline, certifications, JSON blocks…).
// x-data="repeater(@js($rows), {title: '', …})"
Alpine.data('repeater', (rows = [], blank = {}) => ({
    rows: (rows || []).map((r) => ({ ...blank, ...r })),
    add() {
        this.rows.push(JSON.parse(JSON.stringify(blank)));
    },
    remove(i) {
        this.rows.splice(i, 1);
    },
    move(i, dir) {
        const j = i + dir;
        if (j < 0 || j >= this.rows.length) return;
        const [row] = this.rows.splice(i, 1);
        this.rows.splice(j, 0, row);
    },
}));

// Copy-to-clipboard button.
Alpine.data('copyText', (text) => ({
    copied: false,
    copy() {
        navigator.clipboard?.writeText(text).then(() => {
            this.copied = true;
            setTimeout(() => (this.copied = false), 1500);
        });
    },
}));

window.Alpine = Alpine;
Alpine.start();
