import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/admin.css', 'resources/js/admin.js', 'resources/css/app.css', 'resources/js/app.js', 'resources/css/storefront.css', 'resources/js/storefront.js', 'resources/css/print-studio.css', 'resources/js/print-studio.js', 'resources/js/design-order.js', 'resources/css/admin-analytics.css', 'resources/js/analytics-dashboard.js', 'resources/js/orders.js'],
            refresh: true,
        }),
    ],
});
