// The Member record's save-as-you-go lists (#1102, spec #1100): Category history, Languages and
// Board positions save on each add or remove, keep the page's unsaved edits, and say so. After a
// Category history change the Standing card and the next award year come fresh from the server.
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const page = reactive({ url: '/officer/members/7', props: { locale: 'en', timezone: 'America/Toronto', routeSegments: {} } });

type VisitOptions = { preserveState?: boolean; preserveScroll?: boolean; onSuccess?: () => void };
const visits: { method: string; url: string; options: VisitOptions }[] = [];

// Stands in for the server: what it does between the request and the visit's onSuccess.
let server: () => void = () => undefined;

const visit = (method: string, url: string, options: VisitOptions) => {
    visits.push({ method, url, options });
    server();
    options.onSuccess?.();
};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: {
        patch: (url: string, _data: unknown, options: VisitOptions) => visit('patch', url, options),
        delete: (url: string, options: VisitOptions) => visit('delete', url, options),
    },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            recentlySuccessful: false,
            transform: () => form,
            defaults: () => form,
            reset: () => form,
            clearErrors: () => form,
            post: (url: string, options: VisitOptions) => visit('post', url, options),
            patch: (url: string, options: VisitOptions) => visit('patch', url, options),
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key, transChoice: (key: string) => key }));

vi.stubGlobal('route', (name: string) => `/${name}`);

import Record from './Record.vue';

const member = {
    id: 7,
    first_name: 'Ada',
    last_name: 'Lovelace',
    email: 'ada@example.test',
    phone: null,
    alternate_phone: null,
    business_phone: null,
    standing: 'applicant',
    groups: [],
    address: { street: null, city: null, province: null, postal_code: null, country: null },
    membership_number: null,
    membership_expiry: null,
    membership_lifetime: false,
    amount_paid: null,
    paid_through_year: null,
    fee_category: null,
    entry_year: 2020,
    service_awards: [],
    last_award_year: null,
    next_award_year: null,
    other_awards: null,
    emergency_contact: null,
    emergency_contact_number: null,
    newsletter_opt_in: false,
    status_date: null,
    code_of_conduct_year: null,
    renewal_year: null,
    renewal_status: null,
    renewal_placements: null,
    renewal_other: null,
    record_form_placements: null,
    record_form_other: null,
    mentor_name: null,
    volunteer_experience: null,
    past_experience: null,
    education: null,
    notes: null,
    last_sign_in_at: null,
    departure_reason: null,
    languages: [{ id: 3, language_code: 'en', speaks: true, reads: true, writes: true }],
    board_positions: [{ id: 5, position: 'Treasurer', years: '2024' }],
};

const mountRecord = () =>
    mount(Record, {
        props: {
            member,
            feeCategories: [],
            serviceAwards: [],
            boardPositionSuggestions: [],
            signInsCount: 0,
            lastUpdated: null,
            categoryHistory: [{ id: 11, category: 'applicant', date: '2020-01-01', departure_reason: null }],
            categories: ['current', 'resigned'],
            departureReasons: [],
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
    });

type Wrapper = ReturnType<typeof mountRecord>;

const input = (wrapper: Wrapper, id: string) => wrapper.find<HTMLInputElement>(`#${id}`);

const visitTo = (name: string) => visits.find((candidate) => candidate.url.startsWith(`/${name}`));

const keepsPageState = (name: string) => {
    const found = visitTo(name);
    expect(found, `no visit to ${name}`).toBeDefined();
    expect(found!.options).toMatchObject({ preserveState: true, preserveScroll: true });
};

const addHistoryEntry = async (wrapper: Wrapper) => {
    await wrapper.find('#history_category').setValue('current');
    await input(wrapper, 'history_date').setValue('2026-12-01');
    await wrapper.find('#category-history form').trigger('submit');
};

describe('Member record lists', () => {
    beforeEach(() => {
        visits.length = 0;
        server = () => undefined;
    });

    it('keeps an unsaved address when a Category history entry is added', async () => {
        const wrapper = mountRecord();
        await input(wrapper, 'address_street').setValue('100 Queens Park');

        await addHistoryEntry(wrapper);

        keepsPageState('members.category-changes.store');
        expect(input(wrapper, 'address_street').element.value).toBe('100 Queens Park');
    });

    it('keeps page state when a Category history entry is removed', async () => {
        const wrapper = mountRecord();

        await wrapper.find('#category-history button[aria-label="records.history.remove"]').trigger('click');

        keepsPageState('members.category-changes.destroy');
    });

    it('keeps page state when a Language or Board position is removed', async () => {
        const wrapper = mountRecord();

        await wrapper.find('#languages button[aria-label]').trigger('click');
        await wrapper
            .findAll('#board button')
            .find((button) => button.attributes('aria-label')?.length)!
            .trigger('click');

        keepsPageState('members.languages.destroy');
        keepsPageState('members.board-positions.destroy');
    });

    it('refreshes the Standing card and the next award year after a Category history entry', async () => {
        const wrapper = mountRecord();
        await input(wrapper, 'address_street').setValue('100 Queens Park');
        server = () => wrapper.setProps({ member: { ...member, standing: 'current', next_award_year: 2025 } });

        await addHistoryEntry(wrapper);

        expect(wrapper.find('#standing').text()).toContain('member.standing.current');
        expect(input(wrapper, 'next_award_year').element.value).toBe('2025');
        expect(input(wrapper, 'address_street').element.value).toBe('100 Queens Park');
    });

    it('takes the next award year from the server after an entry is removed too', async () => {
        const wrapper = mountRecord();
        server = () => wrapper.setProps({ member: { ...member, next_award_year: 2030 } });

        await wrapper.find('#category-history button[aria-label="records.history.remove"]').trigger('click');

        expect(input(wrapper, 'next_award_year').element.value).toBe('2030');
    });

    it('says the three lists save as you make them', () => {
        const wrapper = mountRecord();

        for (const section of ['category-history', 'languages', 'board']) {
            expect(wrapper.find(`#${section}`).text()).toContain('forms.saves_as_you_go');
        }
    });
});
