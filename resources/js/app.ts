import '../css/app.css';

import { createPageViewTracker, dropStaleSessionIdentity, posthogConfig } from '@/lib/analytics';
import { mountOnce } from '@/lib/mountOnce';
import { createInertiaApp, router } from '@inertiajs/vue3';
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

// PostHog analytics (ADR-0045): one page view per visit plus PostHog's clicks, only when the
// server shares the `analytics` prop. PostHog is imported on the first such page, so with no key
// it is never fetched.
const trackPageView = createPageViewTracker(async ({ key, host }) => {
    const { default: posthog } = await import('posthog-js');
    posthog.init(key, posthogConfig(host));
    dropStaleSessionIdentity(posthog);

    return posthog;
});
router.on('navigate', (event) => trackPageView(event.detail.page));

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
