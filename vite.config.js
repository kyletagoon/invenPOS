import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/payment-verification.js', 'resources/js/event-selection.js', 'resources/js/exchange-grid.js', 'resources/js/login.js', 'resources/js/unsaved-changes.js', 'resources/js/password-rules.js'],
            refresh: true,
        }),
    ],
});
