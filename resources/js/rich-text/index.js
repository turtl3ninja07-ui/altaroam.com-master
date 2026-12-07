// Rich-text editor for HTML fields (admin + dashboards): x-data="richText" around a <textarea>.
// The textarea stays the form field (works without JS); Tiptap lives in ./editor.js and is
// only downloaded, as a separate chunk, when a page actually contains an editor.
export default function richText() {
    let ctl = null;

    return {
        ready: false,
        failed: false,
        focused: false,
        active: {},
        canUndo: false,
        canRedo: false,
        chars: 0,
        link: { open: false, url: '', blank: false, error: false, editing: false },
        init() {
            const textarea = this.$el.querySelector('textarea');
            if (!textarea || textarea.disabled) return;
            import('./editor.js')
                .then(({ mount }) => {
                    if (!this.$el.isConnected) return;
                    ctl = mount(this, textarea);
                    this.ready = true;
                })
                .catch((error) => {
                    this.failed = true;
                    console.error('richText', error);
                });
        },
        destroy() {
            ctl?.destroy();
            ctl = null;
        },
        run(command) {
            ctl?.run(command);
        },
        openLink() {
            ctl?.openLink();
        },
        applyLink() {
            ctl?.applyLink();
        },
        removeLink() {
            ctl?.removeLink();
        },
        closeLink(refocus) {
            ctl?.closeLink(refocus);
        },
        // x-effect="external(row.content)" keeps the editor in step with x-model data
        external(value) {
            ctl?.setValue(value);
        },
    };
}

document.addEventListener('alpine:init', () => window.Alpine.data('richText', richText));
