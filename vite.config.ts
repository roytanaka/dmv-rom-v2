/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import i18n from 'laravel-vue-i18n/vite';
import path from 'path';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        // The Laravel plugin runs the dev server and the build; Vitest needs neither, and the
        // plugin refuses to start when CI is set, so the component tests leave it out.
        ...(process.env.VITEST
            ? []
            : [
                  laravel({
                      input: ['resources/js/app.ts'],
                      refresh: true,
                  }),
              ]),
        // Compiles lang/{locale}/*.php into lang/php_{locale}.json so the Vue
        // bridge reads the same Laravel translation files as the backend (ADR-0004).
        i18n(),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, './resources/js'),
        },
    },
    // Component tests (#1001) are *.spec.ts under Vitest with a DOM; the plain
    // logic tests stay *.test.ts under `node --test` (test:unit).
    test: {
        include: ['resources/js/**/*.spec.ts'],
        environment: 'happy-dom',
    },
});
