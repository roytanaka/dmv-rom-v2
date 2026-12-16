// DMV Settings › one Group on the Save bar (#1101, spec #1100): after a save, the server's values
// are the ones Discard puts back.
import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const page = reactive({ url: '/dmv-settings/groups/docents', props: { locale: 'en', routeSegments: {} } });

type VisitOptions = { preserveScroll?: boolean; onSuccess?: () => void };

// Stands in for the server: what it does between the request and the visit's onSuccess.
let server: () => void = () => undefined;

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    useForm: (initial: Record<string, unknown>) => {
        let defaults = { ...initial };
        const data = () => Object.fromEntries(Object.keys(initial).map((key) => [key, (form as Record<string, unknown>)[key]]));
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            recentlySuccessful: false,
            data,
            transform: () => form,
            defaults: (values?: Record<string, unknown>) => (defaults = values ?? data()),
            reset: () => Object.assign(form, defaults),
            clearErrors: () => (form.errors = {}),
            patch: (_url: string, options: VisitOptions) => {
                server();
                options.onSuccess?.();
            },
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key, transChoice: (key: string) => key }));

vi.stubGlobal('route', (name: string) => `/${name}`);

import Group from './Group.vue';

const group = {
    id: 9,
    slug: 'docents',
    name: 'Docents',
    parent_id: 2,
    kind: 'group',
    listing_visibility: 'listed',
    display_order: 0,
    logo_key: null,
    time_boxed: false,
    start_date: null,
    end_date: null,
    hours_multiplier: '1.00',
    archived: false,
    endedOn: null,
    has_meetings: false,
    has_documents: false,
    has_scheduling: false,
    has_vetting: false,
    has_bookings: false,
    has_objects: false,
    collects_visitor_count: false,
    collects_extra_interactions: false,
    collects_visitor_provenance: false,
    visitor_figures_await_booking: false,
};

const mountGroup = () =>
    mount(Group, {
        props: {
            can: { administerGroups: true },
            group,
            parents: [{ id: 2, name: 'Volunteers', depth: 0, sectionId: 2 }],
            kinds: ['group'],
            visibilities: ['listed'],
            logos: [],
            lastChanged: null,
            counts: {},
            groupHref: '/groups/docents',
            groupsHref: '/dmv-settings/groups',
            stewardshipsHref: '/dmv-settings/stewardships',
            groupListsHref: '/dmv-settings/group-lists',
        },
        attachTo: document.body,
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' }, DmvSettingsTabs: true } },
    });

describe('DMV Settings › Group', () => {
    it('puts back the saved name, not the one from page load, on Discard after a save', async () => {
        const wrapper = mountGroup();
        const name = () => wrapper.find<HTMLInputElement>('#group-name');
        server = () => wrapper.setProps({ group: { ...group, name: 'Gallery Docents' } });

        await name().setValue('Gallery Docents');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        await name().setValue('Something else');
        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'forms.discard')!
            .trigger('click');

        expect(name().element.value).toBe('Gallery Docents');
        wrapper.unmount();
    });
});
