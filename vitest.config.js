import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [vue()],
    test: {
        environment: 'jsdom',
        include: ['tests/frontend/**/*.spec.{js,ts}', 'resources/js/__tests__/**/*.spec.{js,ts}'],
        globals: false,
    },
});
