import { fileURLToPath } from 'node:url';
import { resolve } from 'node:path';
import { readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';

const root = fileURLToPath(new URL('.', import.meta.url));

// Every HTML page in the frontend becomes a build entry automatically.
const pages = Object.fromEntries([
    ['index', resolve(root, 'index.html')],
    ['login', resolve(root, 'login.html')],
    ['certificate', resolve(root, 'certificate.html')],
    ...['admin', 'trainer', 'student'].flatMap((dir) => readdirSync(resolve(root, dir))
        .filter((file) => file.endsWith('.html'))
        .map((file) => [`${dir}-${file.replace('.html', '')}`, resolve(root, dir, file)])),
]);

export default defineConfig({
    root,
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
        outDir: resolve(root, '../backend/public'),
        emptyOutDir: false,
        assetsDir: 'assets/build',
        rollupOptions: { input: pages },
    },
});
