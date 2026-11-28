import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                // Self-hosted Inter latin woff2 files (copied from Bunny Fonts, SIL OFL 1.1).
                // bunny() emits one @font-face per format with identical descriptors, so the
                // browser picks the last one (woff) and the woff2 preloads go unused.
                // Only 400, 500 and 600 upright are painted on first load of the public pages.
                local('Inter', {
                    variants: ([400, 500, 600, 700] as const).flatMap(
                        (weight) =>
                            (['normal', 'italic'] as const).map((style) => ({
                                src: `resources/fonts/inter-latin-${weight}-${style}.woff2`,
                                weight,
                                style,
                            })),
                    ),
                    preload: [
                        { weight: 400, style: 'normal' },
                        { weight: 500, style: 'normal' },
                        { weight: 600, style: 'normal' },
                    ],
                }),
            ],
        }),
        inertia(),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    build: {
        rolldownOptions: {
            output: {
                codeSplitting: {
                    groups: [
                        // Lucide splits one tiny chunk (150 to 400 B) per icon, each one
                        // a request on slow connections. Group them into one chunk.
                        {
                            name: 'icons',
                            test: /node_modules[\\/]lucide-react/,
                        },
                    ],
                },
            },
        },
    },
    server: {
        // Listen on every interface so the Vite container is reachable from
        // the host browser and from the app container (dev SSR).
        host: '0.0.0.0',
        port: 5173,
        strictPort: true,
        // The app container calls the dev SSR endpoint at http://vite:5173.
        allowedHosts: ['vite'],
        // The browser connects to the dev server through the published port.
        hmr: {
            host: 'localhost',
        },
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
            '.mcp.json',
            'boost.json',
            'composer.json',
            'docs/**',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            entryPoint: 'resources/css/app.css',
        },
    },
});
