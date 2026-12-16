// Account settings › Profile on the shared form parts (#1080): its heading groups are section
// cards with an index, and one Save bar submits every field; an error marks its field and section.
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const page = reactive({
    url: '/settings/profile',
    props: {
        locale: 'en',
        routeSegments: {},
        auth: { user: { first_name: 'Ada', last_name: 'Lovelace', email: 'ada@example.test', photo_url: null } },
    },
});

// The server's answer to the next submit: the errors it returns, or none.
let serverErrors: Record<string, string> = {};
const submitted: string[] = [];

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { delete: vi.fn() },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            recentlySuccessful: false,
            transform: () => form,
            post: (url: string, options: { onSuccess?: () => void; onError?: (errors: Record<string, string>) => void }) => {
                submitted.push(url);
                form.errors = { ...serverErrors };
                if (Object.keys(serverErrors).length > 0) options.onError?.(serverErrors);
                else options.onSuccess?.();
            },
            reset: () => undefined,
            clearErrors: () => (form.errors = {}),
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key, transChoice: (key: string) => key }));

vi.stubGlobal('route', (name: string) => `/${name}`);

import Profile from './Profile.vue';

const mountProfile = () =>
    mount(Profile, {
        props: {
            can: { update: true },
            photoPublic: false,
            membership: {
                paid_through_year: 2026,
                membership_expiry: null,
                membership_lifetime: false,
                last_award_year: null,
                renewal_year: null,
                payment_pending: false,
            },
        },
        global: {
            stubs: {
                AppLayout: { template: '<div><slot /></div>' },
                SettingsLayout: { template: '<div><slot /></div>' },
            },
        },
    });

const indexEntries = (wrapper: ReturnType<typeof mountProfile>) => wrapper.findAll('nav a').map((a) => a.attributes('href'));

describe('Profile settings', () => {
    beforeEach(() => {
        serverErrors = {};
        submitted.length = 0;
    });

    it('groups the fields into section cards the index links to', () => {
        const wrapper = mountProfile();

        expect(indexEntries(wrapper)).toEqual(['#profile', '#contact', '#address', '#membership']);
        for (const id of ['profile', 'contact', 'address', 'membership']) expect(wrapper.find(`#${id}`).exists()).toBe(true);
        expect(wrapper.find('#contact #phone').exists()).toBe(true);
        expect(wrapper.find('#address #address_city').exists()).toBe(true);
        expect(wrapper.find('#membership #membership_expiry').exists()).toBe(true);
    });

    it('saves every field with the one Save', async () => {
        const wrapper = mountProfile();
        await wrapper.find('form').trigger('submit');

        expect(submitted).toEqual(['/settings.profile.update']);
    });

    it('marks a refused field and its section', async () => {
        serverErrors = { address_city: 'The city is too long.' };
        const wrapper = mountProfile();
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('#address').text()).toContain('The city is too long.');
        const dots = wrapper.findAll('nav [aria-label="settings.profile.has_problem"]');
        expect(dots).toHaveLength(1);
        expect(dots[0].element.parentElement?.getAttribute('href')).toBe('#address');
    });
});
