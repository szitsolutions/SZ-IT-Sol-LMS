import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

const frontendRoot = fileURLToPath(new URL('.', import.meta.url));

export default defineConfig({
    root: frontendRoot,
    plugins: [tailwindcss()],
    server: {
        host: '127.0.0.1',
        port: 5173,
        proxy: {
            '/api': 'http://127.0.0.1:8000',
            '/sanctum': 'http://127.0.0.1:8000',
        },
    },
    build: {
        outDir: resolve(frontendRoot, '../backend/public'),
        emptyOutDir: false,
        assetsDir: 'assets/build',
        rollupOptions: {
            input: {
                index: resolve(frontendRoot, 'index.html'),
                login: resolve(frontendRoot, 'login.html'),
                adminDashboard: resolve(frontendRoot, 'admin/dashboard.html'),
                trainerDashboard: resolve(frontendRoot, 'trainer/dashboard.html'),
                studentDashboard: resolve(frontendRoot, 'student/dashboard.html'),
            },
        },
    },
});
