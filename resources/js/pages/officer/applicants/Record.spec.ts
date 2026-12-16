// The Applicant record's section index and full Save bar (#1104, spec #1100): the index lists the
// nine sections, the bar counts unsaved changes (a Languages change is one) and errors, Discard
// puts the record back, and a reader without edit rights gets the index and last-changed line only.
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const page = reactive({ url: '/officer/applicants/4', props: { locale: 'en', timezone: 'America/Toronto', routeSegments: {} } });

// The server's answer to the next save: the errors it returns, or none.
let serverErrors: Record<string, string> = {};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { delete: vi.fn() },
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
            patch: (_url: string, options: { onSuccess?: () => void; onError?: (errors: Record<string, string>) => void }) => {
                form.errors = { ...serverErrors };
                if (Object.keys(serverErrors).length > 0) options.onError?.(serverErrors);
                else options.onSuccess?.();
            },
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string) => key,
    transChoice: (key: string, count: number) => `${key}:${count}`,
}));

vi.stubGlobal('route', (name: string) => `/${name}`);

import Record from './Record.vue';

const applicant = {
    id: 4,
    first_name: 'Ada',
    last_name: 'Lovelace',
    email: 'ada@example.test',
    phone: '4165550100',
    alternate_phone: null,
    business_phone: null,
    address_street: null,
    address_city: null,
    address_province: null,
    address_postal_code: null,
    address_country: null,
    membership_number: null,
    membership_expiry: null,
    membership_lifetime: false,
    emergency_contact: null,
    emergency_contact_number: null,
    status: 'new',
    status_date: null,
    departure_reason: null,
    placement_group_id: null,
    mentor_id: null,
    entered_by_applicant: false,
    applied_on: '2026-11-01',
    entry_year: null,
    member_id: null,
    notes: null,
    volunteer_experience: null,
    past_experience: null,
    education: null,
    languages: [{ language_code: 'en', speaks: true, reads: true, writes: true }],
};

const mountRecord = (canEdit = true) =>
    mount(Record, {
        props: {
            applicant,
            canEdit,
            canDelete: false,
            statuses: ['new', 'incomplete'],
            departureReasons: [],
            mentors: [],
            placements: [],
            enteredBy: null,
            lastUpdated: { name: 'Grace Hopper', date: '2026-12-01' },
            canOpenMember: false,
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' }, ApplicantRecordActions: true } },
    });

type Wrapper = ReturnType<typeof mountRecord>;

const indexEntries = (wrapper: Wrapper) => wrapper.findAll('nav a').map((a) => a.attributes('href'));
const indexEntry = (wrapper: Wrapper, id: string) => wrapper.findAll('nav a').find((a) => a.attributes('href') === `#${id}`)!;
const button = (wrapper: Wrapper, label: string) => wrapper.findAll('button').find((candidate) => candidate.text() === label);
const bar = (wrapper: Wrapper) => wrapper.find('[role="status"]');

describe('Applicant record', () => {
    beforeEach(() => {
        serverErrors = {};
    });

    it('lists its nine sections in the index, in page order', () => {
        expect(indexEntries(mountRecord())).toEqual([
            '#intake',
            '#identity',
            '#contact',
            '#address',
            '#emergency',
            '#rom',
            '#languages',
            '#background',
            '#notes',
        ]);
    });

    it('counts unsaved changes, a Languages change as one, and Discard puts them back', async () => {
        const wrapper = mountRecord();
        await wrapper.find('#first_name').setValue('Augusta');
        expect(bar(wrapper).text()).toBe('forms.unsaved:1');

        await wrapper.find('#language-fr-speaks').trigger('click');
        expect(bar(wrapper).text()).toBe('forms.unsaved:2');

        await button(wrapper, 'forms.discard')!.trigger('click');

        expect(wrapper.find('[role="status"]').exists()).toBe(false);
        expect(wrapper.find<HTMLInputElement>('#first_name').element.value).toBe('Ada');
        expect(wrapper.find('#language-fr-speaks').attributes('data-state')).toBe('unchecked');
    });

    it('counts errors and puts a dot beside each section that has one', async () => {
        serverErrors = { email: 'Taken.', 'languages.0.language_code': 'Too long.' };
        const wrapper = mountRecord();

        await wrapper.find('form').trigger('submit');

        expect(bar(wrapper).text()).toBe('forms.problems:2');
        expect(indexEntry(wrapper, 'identity').find('[role="img"]').exists()).toBe(true);
        expect(indexEntry(wrapper, 'languages').find('[role="img"]').exists()).toBe(true);
        expect(indexEntry(wrapper, 'intake').find('[role="img"]').exists()).toBe(false);
    });

    it('gives a reader without edit rights the index and last-changed line, but no Discard or Save', () => {
        const wrapper = mountRecord(false);

        expect(indexEntries(wrapper)).toHaveLength(9);
        expect(wrapper.text()).toContain('forms.last_changed');
        expect(button(wrapper, 'forms.discard')).toBeUndefined();
        expect(button(wrapper, 'forms.save_changes')).toBeUndefined();
    });
});
