// Renewal settings on the full Save bar (#1105, spec #1100): the section index, the unsaved count
// (a picked attachment is one change; a blank line in the addresses is none), Discard, and a
// section's error dot.
import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

type Options = { preserveState?: boolean; onSuccess?: () => void };
const submitted: Record<string, unknown>[] = [];
const submitOptions: Options[] = [];
let serverErrors: Record<string, string> = {};
// Stands in for the server on a successful save: what it does before the visit's onSuccess.
let server: () => void = () => undefined;

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { locale: 'en' } }),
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
            post: (_url: string, options: Options) => {
                submitted.push(data());
                submitOptions.push(options);
                form.errors = { ...serverErrors };
                if (Object.keys(serverErrors).length === 0) {
                    server();
                    options.onSuccess?.();
                }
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

import RenewalSettings from './RenewalSettings.vue';

const settings = {
    show_renewal: true,
    renewal_year: 2027,
    active_send_date: '2027-01-05',
    sustaining_send_date: '2027-01-06',
    active_opening_message: null,
    sustaining_opening_message: 'Sustaining opening',
    active_message_1: 'Active one',
    active_message_2: 'Active two',
    sustaining_message_1: 'Sustaining one',
    sustaining_message_2: 'Sustaining two',
    external_addresses: ['a@example.test', 'b@example.test'],
    attachment: null,
};

const mountPage = () =>
    mount(RenewalSettings, {
        attachTo: document.body,
        props: {
            settings,
            counts: null,
            lastUpdated: { name: 'Ada Lovelace', date: '2026-12-01' },
        },
        global: { stubs: { AppLayout: { template: '<div><slot /></div>' } } },
    });

const pickFile = async (wrapper: ReturnType<typeof mountPage>) => {
    const input = wrapper.find('#sustaining_attachment').element as HTMLInputElement;
    const file = new File(['pdf'], 'letter.pdf', { type: 'application/pdf' });
    Object.defineProperty(input, 'files', { value: [file], configurable: true });
    await wrapper.find('#sustaining_attachment').trigger('change');

    return file;
};

describe('Renewal settings', () => {
    beforeEach(() => {
        submitted.length = 0;
        submitOptions.length = 0;
        serverErrors = {};
        server = () => undefined;
        document.body.innerHTML = '';
    });

    it('lists its four sections in the index', () => {
        const wrapper = mountPage();

        expect(wrapper.findAll('nav a').map((a) => a.attributes('href'))).toEqual(['#renewal', '#active', '#sustaining', '#external']);
    });

    it('shows the last-changed line', () => {
        expect(mountPage().text()).toContain('forms.last_changed');
    });

    it('counts each changed field and Discard puts them back', async () => {
        const wrapper = mountPage();
        expect(wrapper.text()).not.toContain('forms.unsaved');

        await wrapper.find('#renewal_year').setValue('2028');
        await wrapper.find('#active_message_1').setValue('Changed');
        expect(wrapper.text()).toContain('forms.unsaved:2');

        const discard = wrapper.findAll('button').find((button) => button.text() === 'forms.discard');
        await discard!.trigger('click');

        expect(wrapper.text()).not.toContain('forms.unsaved');
        expect((wrapper.find('#renewal_year').element as HTMLInputElement).value).toBe('2027');
        expect((wrapper.find('#active_message_1').element as HTMLTextAreaElement).value).toBe('Active one');
    });

    it('counts a picked attachment as one change; Discard clears it and empties the input', async () => {
        const wrapper = mountPage();

        await pickFile(wrapper);
        expect(wrapper.text()).toContain('forms.unsaved:1');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'forms.discard')!
            .trigger('click');

        expect(wrapper.text()).not.toContain('forms.unsaved');
        expect((wrapper.find('#sustaining_attachment').element as HTMLInputElement).files?.length ?? 0).toBe(0);

        await wrapper.find('form').trigger('submit');
        expect(submitted[0].sustaining_attachment).toBeNull();
    });

    it('sends a picked attachment with the save', async () => {
        const wrapper = mountPage();
        await pickFile(wrapper);

        await wrapper.find('form').trigger('submit');

        expect((submitted[0].sustaining_attachment as File).name).toBe('letter.pdf');
    });

    it('counts the addresses only when their trimmed, non-blank lines change', async () => {
        const wrapper = mountPage();
        const box = wrapper.find('#external_addresses');

        await box.setValue('a@example.test\n\n  b@example.test  \n');
        expect(wrapper.text()).not.toContain('forms.unsaved');

        await box.setValue('a@example.test\nc@example.test');
        expect(wrapper.text()).toContain('forms.unsaved:1');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'forms.discard')!
            .trigger('click');
        expect((box.element as HTMLTextAreaElement).value).toBe('a@example.test\nb@example.test');
        expect(wrapper.text()).not.toContain('forms.unsaved');
    });

    it('shows the opening messages, blank when unset, and sends them with the save', async () => {
        const wrapper = mountPage();
        expect((wrapper.find('#active_opening_message').element as HTMLTextAreaElement).value).toBe('');
        expect((wrapper.find('#sustaining_opening_message').element as HTMLTextAreaElement).value).toBe('Sustaining opening');

        await wrapper.find('#active_opening_message').setValue('Time to renew');
        expect(wrapper.text()).toContain('forms.unsaved:1');
        await wrapper.find('form').trigger('submit');

        expect(submitted[0].active_opening_message).toBe('Time to renew');
        expect(submitted[0].sustaining_opening_message).toBe('Sustaining opening');
    });

    it('sends the addresses trimmed with blank lines dropped', async () => {
        const wrapper = mountPage();

        await wrapper.find('#external_addresses').setValue(' a@example.test \n\nc@example.test\n');
        await wrapper.find('form').trigger('submit');

        expect(submitted[0].external_addresses).toEqual(['a@example.test', 'c@example.test']);
    });

    it('counts the errors and dots the section that has one', async () => {
        serverErrors = { 'external_addresses.1': 'Not an address.', active_send_date: 'Required.' };
        const wrapper = mountPage();

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('forms.problems:2');
        const dotted = wrapper.findAll('nav a').filter((a) => a.find('[role="img"]').exists());
        expect(dotted.map((a) => a.attributes('href'))).toEqual(['#active', '#external']);
        expect(wrapper.text()).toContain('Not an address.');
    });

    it('keeps page state on save, and Discard then puts back the saved values', async () => {
        const wrapper = mountPage();
        server = () => wrapper.setProps({ settings: { ...settings, active_message_1: 'Saved', external_addresses: ['c@example.test'] } });

        await wrapper.find('#active_message_1').setValue('Saved');
        await wrapper.find('#external_addresses').setValue('c@example.test');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(submitOptions[0]).toMatchObject({ preserveState: true });
        expect(wrapper.text()).not.toContain('forms.unsaved');

        await wrapper.find('#active_message_1').setValue('Edited again');
        await wrapper.find('#external_addresses').setValue('d@example.test');
        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'forms.discard')!
            .trigger('click');

        expect((wrapper.find('#active_message_1').element as HTMLTextAreaElement).value).toBe('Saved');
        expect((wrapper.find('#external_addresses').element as HTMLTextAreaElement).value).toBe('c@example.test');
        expect(wrapper.text()).not.toContain('forms.unsaved');
    });
});
