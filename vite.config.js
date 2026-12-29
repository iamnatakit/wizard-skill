import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    resolve: {alias: {'buffer':'buffer/'}},
    build: {target:'es2022'},
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/admin.css', 'resources/js/admin.js','resources/js/shop.js','resources/css/sales-chat.css','resources/js/sales-chat.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
