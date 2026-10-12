import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';

// Standalone config (not vite.config.js) so the laravel-vite-plugin and its
// @vite() directive handling stay out of the unit-test pipeline.
export default defineConfig({
    plugins: [vue()],
    test: {
        environment: 'jsdom',
        globals: true,
        include: ['resources/**/*.spec.js', 'scripts/**/*.spec.js'],
        setupFiles: ['resources/dashboard/test-setup.js'],
    },
});
