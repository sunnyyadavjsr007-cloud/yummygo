import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/storefront.css',
                'resources/css/storefront-mobile-fix.css',
                'resources/css/storefront-reference-home.css',
                'resources/js/app.js',
                'resources/js/storefront.js',
            ],
            refresh: true,
        }),
    ],
});
