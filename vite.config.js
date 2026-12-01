import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/regie.js',
                'resources/js/regie-ipf.js',
                'resources/js/arbitre.js',
                'resources/js/jury.js',
                'resources/js/ecrans-ipf.js',
                'resources/js/classement-ipf.js',
                'resources/js/live.js',
                'resources/js/classement.js',
                'resources/js/chargeurs.js',
                'resources/js/chauffe.js',
                'resources/js/pause-gestion.js',
                'resources/js/bandeau.js',
            ],
            refresh: true,
        }),
    ],
});
