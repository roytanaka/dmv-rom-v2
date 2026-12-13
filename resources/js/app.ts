import '../css/app.css';

import { mountOnce } from '@/lib/mountOnce';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { i18nVue } from 'laravel-vue-i18n';
import type { LanguageJsonFileInterface } from 'laravel-vue-i18n/interfaces/language-json-file';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

// Extend Vite's ImportMetaEnv with app-specific keys.
declare global {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
    }
}

const appName = import.meta.env.VITE_APP_NAME || 'ROM DMV';

createInertiaApp({
    title: (title) => `${title} | ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        // Boot the i18n bridge in the locale resolved server-side from the URL
        // (shared as an Inertia prop), so chrome renders correctly on first paint.
        const locale = (props.initialPage.props.locale as string) ?? 'en';

        const app = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue);

        // Mount only after the locale's translations load, so a hard load never shows raw
        // keys (#996). Costs first paint one small JSON fetch. A failed fetch still fires
        // onLoad (the library swallows it), so the app mounts with raw keys, never blank.
        app.use(i18nVue, {
            lang: locale,
            resolve: async (lang: string) => {
                const langs = import.meta.glob<LanguageJsonFileInterface>('../../lang/*.json');
                return await langs[`../../lang/php_${lang}.json`]();
            },
            onLoad: mountOnce(() => app.mount(el)),
        });
    },
    progress: {
        color: '#4B5563',
    },
});
