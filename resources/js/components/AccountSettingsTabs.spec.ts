// Account settings keeps three pages, reached from the section tab strip the Group pages use (#1079).
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive, ref } from 'vue';

const page = reactive({
    url: '/settings/password',
    props: {
        locale: 'en',
        routeSegments: { fr: { settings: 'parametres', profile: 'profil', password: 'mot-de-passe', skills: 'competences' } } as Record<
            string,
            Record<string, string>
        >,
    },
});

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));

const wide = ref(true);
vi.mock('@vueuse/core', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@vueuse/core')>()),
    useMediaQuery: () => wide,
}));

import AccountSettingsTabs from './AccountSettingsTabs.vue';

const links = (wrapper: ReturnType<typeof mount>) =>
    wrapper.findAll('nav a').map((a) => ({ href: a.attributes('href'), label: a.text(), current: a.attributes('aria-current') }));

describe('AccountSettingsTabs', () => {
    beforeEach(() => {
        page.url = '/settings/password';
        page.props.locale = 'en';
        wide.value = true;
    });

    it('shows Profile, Password and Skills as tabs, marking the current page', () => {
        expect(links(mount(AccountSettingsTabs))).toEqual([
            { href: '/settings/profile', label: 'settings.nav.profile', current: undefined },
            { href: '/settings/password', label: 'settings.nav.password', current: 'page' },
            { href: '/settings/skills', label: 'settings.nav.skills', current: undefined },
        ]);
    });

    it('links to the French twins on a French page', () => {
        page.props.locale = 'fr';
        page.url = '/fr/parametres/competences';

        expect(links(mount(AccountSettingsTabs))).toEqual([
            { href: '/fr/parametres/profil', label: 'settings.nav.profile', current: undefined },
            { href: '/fr/parametres/mot-de-passe', label: 'settings.nav.password', current: undefined },
            { href: '/fr/parametres/competences', label: 'settings.nav.skills', current: 'page' },
        ]);
    });

    it('names the current page on the Section dropdown on a phone', () => {
        wide.value = false;

        const wrapper = mount(AccountSettingsTabs);

        expect(wrapper.find('nav').exists()).toBe(false);
        expect(wrapper.find('button').text()).toContain('settings.nav.password');
    });
});
