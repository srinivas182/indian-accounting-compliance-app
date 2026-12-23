import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [
        ...(process.env.VITEST ? [] : [laravel({ input: ['resources/css/app.css', 'resources/js/app.tsx'], refresh: true })]),
        react(),
        tailwindcss(),
    ],
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
    test: { environment: 'jsdom', include: ['resources/js/**/*.test.{ts,tsx}'] },
});
