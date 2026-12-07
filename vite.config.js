import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Public site: legacy CSS cascade ported from the WP theme/plugins (no Tailwind preflight)
                'resources/css/site.css',
                'resources/css/ecosystem.css',
                'resources/js/site.js',
                // Frameable /embed/* widgets (own minimal layout)
                'resources/css/embed.css',
                'resources/js/embed.js',
                // Admin + dashboards: Tailwind
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
            fonts: [
                // Preload only the weights the first paint uses (body 400, headings 800/900);
                // the rest load on demand via @font-face instead of competing with the LCP image.
                bunny('Inter', { weights: [400, 500, 600, 700, 800, 900], preload: [{ weight: 400 }, { weight: 800 }, { weight: 900 }] }),
                bunny('Abril Fatface', { weights: [400], preload: false }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
