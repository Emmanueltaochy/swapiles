import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/filament/admin/theme.css', 'resources/js/app.js', 'resources/js/stripe-connect-onboarding.js'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    build: {
        // NE PAS vider public/build avant de construire : pendant les ~30 s
        // de construction au déploiement, le site n'avait plus de manifest et
        // affichait des erreurs (« Vite manifest »). Les anciens fichiers
        // restent jusqu'au ménage fait par scripts/deploy.sh.
        emptyOutDir: false,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
