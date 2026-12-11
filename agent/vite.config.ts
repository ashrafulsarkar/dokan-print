import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

// The counter window runs the same Photo Engine as the customer page (§9.7): it is
// imported straight from the web app, with its MediaPipe dependency resolved here.
export default defineConfig({
    plugins: [vue()],
    clearScreen: false,
    resolve: {
        alias: {
            '@engine': fileURLToPath(new URL('../app/resources/js/photo-engine', import.meta.url)),
            '@mediapipe/tasks-vision': fileURLToPath(new URL('./node_modules/@mediapipe/tasks-vision', import.meta.url)),
        },
    },
    server: {
        port: 1420,
        strictPort: true,
        fs: { allow: ['..'] },
    },
    worker: { format: 'es' },
    build: { target: 'es2022' },
});
