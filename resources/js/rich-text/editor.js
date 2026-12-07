// Lazy chunk: Tiptap editor behind Alpine.data('richText') (see ./index.js).
import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import Placeholder from '@tiptap/extension-placeholder';
import '../../css/rich-text.css';

const BLOCK_TAG = /<(p|div|h[1-6]|ul|ol|li|blockquote|table|pre|section|article|figure)[\s>/]/i;
const SAFE_URL = /^(https?:\/\/\S+|mailto:\S+)$/i;

/** Legacy text without block tags (WP wpautop fields): blank lines → <p>, newlines → <br>. */
function autop(html) {
    const text = html.replace(/\r\n?/g, '\n').trim();
    if (text === '' || BLOCK_TAG.test(text) || !text.includes('\n')) return text;

    return text
        .split(/\n\s*\n/)
        .map((p) => `<p>${p.trim().replace(/\n/g, '<br>')}</p>`)
        .join('');
}

/** "example.com" → https://example.com, "a@b.gr" → mailto:; null when not http(s)/mailto. */
export function normalizeUrl(raw) {
    let url = (raw || '').trim();
    if (url === '') return '';
    if (/^[^\s@/:]+@[^\s@/]+\.[^\s@/]+$/.test(url)) {
        url = `mailto:${url}`;
    } else if (!/^[a-z][a-z0-9+.-]*:/i.test(url)) {
        url = `https://${url.replace(/^\/+/, '')}`;
    }

    return SAFE_URL.test(url) ? url : null;
}

export function mount(ui, textarea) {
    const root = ui.$el;
    const surface = root.querySelector('[data-rt-surface]');
    const label = textarea.id ? document.querySelector(`label[for="${CSS.escape(textarea.id)}"]`) : null;
    let ctl;
    let lastValue = textarea.value;

    const refresh = (editor) => {
        ui.active = {
            paragraph: editor.isActive('paragraph'),
            h2: editor.isActive('heading', { level: 2 }),
            h3: editor.isActive('heading', { level: 3 }),
            bold: editor.isActive('bold'),
            italic: editor.isActive('italic'),
            bulletList: editor.isActive('bulletList'),
            orderedList: editor.isActive('orderedList'),
            blockquote: editor.isActive('blockquote'),
            link: editor.isActive('link'),
        };
        ui.canUndo = editor.can().undo();
        ui.canRedo = editor.can().redo();
    };

    const sync = (editor) => {
        const html = editor.isEmpty ? '' : editor.getHTML();
        ui.chars = editor.state.doc.textContent.length;
        if (textarea.value === html) return;
        lastValue = html;
        textarea.value = html;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
        textarea.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const editor = new Editor({
        element: surface,
        content: autop(textarea.value),
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3, 4] },
                code: false,
                codeBlock: false,
                horizontalRule: false,
                link: false,
                trailingNode: false,
            }),
            Link.configure({
                openOnClick: false,
                autolink: false,
                linkOnPaste: true,
                defaultProtocol: 'https',
                HTMLAttributes: { target: null, rel: null, class: null },
                isAllowedUri: (url) => SAFE_URL.test(url),
            }),
            Placeholder.configure({ placeholder: textarea.getAttribute('placeholder') || '' }),
            Extension.create({
                name: 'richTextShortcuts',
                addKeyboardShortcuts: () => ({
                    'Mod-k': () => {
                        ctl.openLink();
                        return true;
                    },
                }),
            }),
        ],
        editorProps: {
            attributes: {
                class: 'rt-content',
                role: 'textbox',
                'aria-multiline': 'true',
                ...(label ? { 'aria-label': label.textContent.trim().replace(/\s+/g, ' ') } : {}),
                ...(textarea.lang ? { lang: textarea.lang } : {}),
            },
        },
        onCreate: ({ editor }) => {
            ui.chars = editor.state.doc.textContent.length;
            refresh(editor);
        },
        onUpdate: ({ editor }) => sync(editor),
        onTransaction: ({ editor }) => refresh(editor),
    });

    textarea.style.display = 'none';
    surface.style.setProperty('--rt-rows', textarea.rows || 8);
    const focusEditor = (event) => {
        event.preventDefault();
        editor.commands.focus();
    };
    label?.addEventListener('click', focusEditor);

    const commands = {
        paragraph: (c) => c.setParagraph(),
        h2: (c) => c.toggleHeading({ level: 2 }),
        h3: (c) => c.toggleHeading({ level: 3 }),
        bold: (c) => c.toggleBold(),
        italic: (c) => c.toggleItalic(),
        bulletList: (c) => c.toggleBulletList(),
        orderedList: (c) => c.toggleOrderedList(),
        blockquote: (c) => c.toggleBlockquote(),
        clear: (c) => c.unsetAllMarks().clearNodes(),
        undo: (c) => c.undo(),
        redo: (c) => c.redo(),
    };

    ctl = {
        run(name) {
            if (name === 'link') return ctl.openLink();
            commands[name]?.(editor.chain().focus()).run();
        },
        openLink() {
            const attrs = editor.getAttributes('link');
            ui.link = { open: true, url: attrs.href || '', blank: attrs.target === '_blank', error: false, editing: !!attrs.href };
            ui.$nextTick(() => {
                const input = root.querySelector('[data-rt-link-input]');
                input?.focus();
                input?.select();
            });
        },
        applyLink() {
            const typed = ui.link.url;
            const href = normalizeUrl(typed);
            if (href === '') return ctl.removeLink();
            if (!href) {
                ui.link.error = true;
                return;
            }
            const blank = ui.link.blank;
            const attrs = { href, target: blank ? '_blank' : null, rel: blank ? 'noopener noreferrer' : null };
            const chain = editor.chain().focus();
            if (editor.state.selection.empty && !editor.isActive('link')) {
                chain.insertContent({ type: 'text', text: typed.trim(), marks: [{ type: 'link', attrs }] }).run();
            } else {
                chain.extendMarkRange('link').setLink(attrs).run();
            }
            ctl.closeLink(false);
        },
        removeLink() {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
            ctl.closeLink(false);
        },
        closeLink(refocus = true) {
            if (!ui.link.open) return;
            ui.link = { open: false, url: '', blank: false, error: false, editing: false };
            if (refocus) editor.commands.focus();
        },
        /** Value changed from outside (x-model in a repeater that re-uses rows). */
        setValue(value) {
            const html = value ?? '';
            if (html === lastValue) return;
            lastValue = html;
            editor.commands.setContent(autop(html), { emitUpdate: false });
            ui.chars = editor.state.doc.textContent.length;
        },
        destroy() {
            label?.removeEventListener('click', focusEditor);
            editor.destroy();
            textarea.style.display = '';
        },
    };

    return ctl;
}
