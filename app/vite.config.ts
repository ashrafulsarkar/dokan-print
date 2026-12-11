import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { cpSync, existsSync, mkdirSync } from 'node:fs';
import { defineConfig, lazyPlugins } from 'vite-plus';

/** Serve the MediaPipe WASM runtime from our own domain (§3 Photo Engine). */
function copyMediapipeWasm() {
    return {
        name: 'dokanprint-copy-mediapipe-wasm',
        buildStart() {
            const from = 'node_modules/@mediapipe/tasks-vision/wasm';
            const to = 'public/mediapipe/wasm';
            if (existsSync(from)) {
                mkdirSync(to, { recursive: true });
                cpSync(from, to, { recursive: true });
                // The print agent's WebView loads the runtime cross-origin.
                cpSync('public/models/.htaccess', `${to}/.htaccess`);
            }
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        copyMediapipeWasm(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        inertia(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        wayfinder({
            formVariants: true,
        }),
    ]),
    worker: {
        format: 'es',
    },
    test: {
        include: ['resources/js/**/*.test.ts'],
        environment: 'node',
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
