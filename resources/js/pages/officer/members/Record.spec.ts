// The Member record's save-as-you-go lists (#1102, spec #1100): Category history, Languages and
// Board positions save on each add or remove, keep the page's unsaved edits, and say so. After a
// Category history change the Standing card and the next award year come fresh from the server.
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const page = reactive({ url: '/officer/members/7', props: { locale: 'en', timezone: 'America/Toronto', routeSegments: {} } });

type VisitOptions = { preserveState?: boolean; preserveScroll?: boolean; onSuccess?: () => void };
const visits: { method: string; url: string; options: VisitOptions }[] = [];

// Stands in for the server: what it does between the request and the visit's onSuccess.
let server: () => void = () => undefined;
// When set, the record's Save fails validation with these errors.
let rejectWith: Record<string, string> | null = null;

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
        let defaults = { ...initial };
        const data = () => Object.fromEntries(Object.keys(initial).map((key) => [key, (form as Record<string, unknown>)[key]]));
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            recentlySuccessful: false,
            data,
            transform: () => form,
            defaults: (values?: Record<string, unknown> | string, value?: unknown) => {
                defaults = typeof values === 'string' ? { ...defaults, [values]: value } : (values ?? data());
            },
            reset: () => Object.assign(form, defaults),
            clearErrors: () => (form.errors = {}),
            post: (url: string, options: VisitOptions) => visit('post', url, options),
            patch: (url: string, options: VisitOptions) => {
                if (rejectWith) {
                    form.errors = rejectWith;
                } else {
                    visit('patch', url, options);
                }
            },
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key, transChoice: (key: string, count: number) => `${key}:${count}` }));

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
    last_award_year: null as number | null,
    next_award_year: null as number | null,
    other_awards: null,
    emergency_contact: null,
    emergency_contact_number: null,
    newsletter_opt_in: false,
    status_date: null,
    code_of_conduct_year: null,
    renewal_year: null,
    renewal_status: null,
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

const renewalPlacements = {
    placements: { items: [] as { name: string; position: string; confirmed: boolean }[], text: null as string | null },
    other: { items: [] as { name: string; position: string }[], texts: [] as string[], text: null as string | null },
};

const mountRecord = (overrides: Partial<typeof member> = {}, placements = renewalPlacements) =>
    mount(Record, {
        props: {
            member: { ...member, ...overrides },
            feeCategories: [],
            serviceAwards: [],
            boardPositionSuggestions: [],
            signInsCount: 0,
            renewalPlacements: placements,
            lastUpdated: null,
            categoryHistory: [{ id: 11, category: 'applicant', date: '2020-01-01', departure_reason: null }],
            categories: ['current', 'resigned'],
            departureReasons: [],
            memberHours: { fiscalYear: 2026, fiscalYears: [2026], months: [], groups: [] },
        },
        attachTo: document.body,
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
    });

type Wrapper = ReturnType<typeof mountRecord>;

const input = (wrapper: Wrapper, id: string) => wrapper.find<HTMLInputElement>(`#${id}`);

const clickButton = (wrapper: Wrapper, label: string) =>
    wrapper
        .findAll('button')
        .find((button) => button.text() === label)!
        .trigger('click');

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
        rejectWith = null;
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

    it('takes the reader from the read-only Category to the add form (#1188)', async () => {
        const scrolledTo: string[] = [];
        const scroll = vi.spyOn(Element.prototype, 'scrollIntoView').mockImplementation(function (this: Element) {
            scrolledTo.push(this.id);
        });
        // The page finds the form by id, so no record from an earlier test may stay in the document.
        document.body.innerHTML = '';
        const wrapper = mountRecord();

        await wrapper.find('#standing a[href="#category-history"]').trigger('click');

        expect(scrolledTo).toEqual(['category-history']);
        expect(document.activeElement).toBe(wrapper.find('#history_category').element);
        scroll.mockRestore();
    });

    it('says the three lists save as you make them', () => {
        const wrapper = mountRecord();

        for (const section of ['category-history', 'languages', 'board']) {
            expect(wrapper.find(`#${section}`).text()).toContain('forms.saves_as_you_go');
        }
    });
});

describe('Member record Save bar', () => {
    beforeEach(() => {
        visits.length = 0;
        server = () => undefined;
        rejectWith = null;
    });

    it('indexes all sixteen sections in page order, read-only Standing, Member hours and Groups included', () => {
        const wrapper = mountRecord();

        const entries = wrapper.findAll('nav[aria-label="forms.sections"] a').map((link) => link.attributes('href'));

        expect(entries).toEqual(
            [
                'standing',
                'category-history',
                'member-hours',
                'identity',
                'contact',
                'address',
                'emergency',
                'rom',
                'dues',
                'awards',
                'renewal',
                'background',
                'languages',
                'notes',
                'groups',
                'board',
            ].map((id) => `#${id}`),
        );
    });

    it('counts each edited field as unsaved, and Discard puts them back', async () => {
        const wrapper = mountRecord();
        await input(wrapper, 'address_street').setValue('100 Queens Park');
        await input(wrapper, 'phone').setValue('416-555-0100');

        expect(wrapper.text()).toContain('forms.unsaved:2');

        await clickButton(wrapper, 'forms.discard');

        expect(input(wrapper, 'address_street').element.value).toBe('');
        expect(input(wrapper, 'phone').element.value).toBe('');
        expect(wrapper.text()).not.toContain('forms.unsaved');
    });

    it('leaves the unsaved count alone when a Category history entry moves the next award year', async () => {
        const wrapper = mountRecord();
        await input(wrapper, 'address_street').setValue('100 Queens Park');
        server = () => wrapper.setProps({ member: { ...member, standing: 'current', next_award_year: 2025 } });

        await addHistoryEntry(wrapper);

        expect(input(wrapper, 'next_award_year').element.value).toBe('2025');
        expect(wrapper.text()).toContain('forms.unsaved:1');
    });

    it('marks an invalid field and its section in the index', async () => {
        const wrapper = mountRecord();
        rejectWith = { email: 'The email must be a valid email address.' };

        await clickButton(wrapper, 'forms.save_changes');

        expect(wrapper.find('#identity').text()).toContain('The email must be a valid email address.');
        expect(wrapper.text()).toContain('forms.problems:1');
        const dotted = wrapper
            .findAll('nav[aria-label="forms.sections"] a')
            .filter((link) => link.find('[aria-label="forms.has_problem"]').exists())
            .map((link) => link.attributes('href'));
        expect(dotted).toEqual(['#identity']);
    });

    it('counts a typed note as one unsaved change and empties it after a save', async () => {
        const wrapper = mountRecord();
        await wrapper.find('#new_note').setValue('Called about the renewal.');

        expect(wrapper.text()).toContain('forms.unsaved:1');

        await clickButton(wrapper, 'forms.save_changes');
        await flushPromises();

        expect(wrapper.find<HTMLTextAreaElement>('#new_note').element.value).toBe('');
        expect(wrapper.text()).not.toContain('forms.unsaved');
    });

    it('leaves no unsaved change after Discard when the stored next award year is not five after the last', async () => {
        const wrapper = mountRecord({ last_award_year: 2020, next_award_year: 2027 });
        await input(wrapper, 'last_award_year').setValue('2021');

        expect(input(wrapper, 'next_award_year').element.value).toBe('2026');

        await clickButton(wrapper, 'forms.discard');
        await flushPromises();

        expect(input(wrapper, 'last_award_year').element.value).toBe('2020');
        expect(input(wrapper, 'next_award_year').element.value).toBe('2027');
        expect(wrapper.text()).not.toContain('forms.unsaved');
    });

    it('plans the next award year again after Discard drops a typed-over one', async () => {
        const wrapper = mountRecord({ last_award_year: 2020, next_award_year: 2025 });
        await input(wrapper, 'next_award_year').setValue('2030');
        await clickButton(wrapper, 'forms.discard');
        await flushPromises();

        await input(wrapper, 'last_award_year').setValue('2022');

        expect(input(wrapper, 'next_award_year').element.value).toBe('2027');
    });
});

describe('Member record renewal placements', () => {
    it('lists each placement with its position and whether it was confirmed, in words', () => {
        const wrapper = mountRecord(
            {},
            {
                placements: {
                    items: [
                        { name: 'Docents', position: 'Member', confirmed: true },
                        { name: 'Outreach', position: 'Chair', confirmed: false },
                    ],
                    text: null,
                },
                other: { items: [{ name: 'Library', position: 'Co-Chair' }], texts: ['Bus trips'], text: null },
            },
        );

        const rows = wrapper.find('[data-test="renewal-placements"]').findAll('tbody tr');
        expect(rows.map((row) => row.text())).toEqual([
            expect.stringMatching(/Docents.*Member.*records\.placements\.confirmed/),
            expect.stringMatching(/Outreach.*Chair.*records\.placements\.not_confirmed/),
        ]);
        expect(wrapper.find('[data-test="renewal-other"]').text()).toContain('Library');
        expect(wrapper.find('[data-test="renewal-other"]').text()).toContain('Bus trips');
        expect(wrapper.find('textarea#renewal_placements').exists()).toBe(false);
    });

    it('shows plain text as text, and says so in one line when nothing is saved', () => {
        const wrapper = mountRecord({}, { placements: { items: [], text: 'docent, gi' }, other: { items: [], texts: [], text: null } });

        expect(wrapper.find('[data-test="renewal-placements"]').text()).toContain('docent, gi');
        expect(wrapper.find('[data-test="renewal-other"]').text()).toContain('records.placements.other_none');
    });
});
