import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/dashboard/app.js'],
            refresh: true,
        }),
        vue(),
    ],
    server: {
        // 5173 is reserved for another app; pin Vite here and fail loudly if taken.
        port: 8051,
        strictPort: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
