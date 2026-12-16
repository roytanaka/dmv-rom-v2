// The Group tours section's Booking types list (#1076, spec #1071): it saves as you go, inside the
// Settings form. Each row has one Edit button (name, rates, retire or restore in a dialog), retired
// types fold under "Show N retired", and every list action keeps the page's unsaved form state.
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const routerCalls: { method: string; url: string; data: unknown; options: Record<string, unknown> }[] = [];
const formCalls: { method: string; url: string; options: Record<string, unknown> }[] = [];

vi.mock('@inertiajs/vue3', () => ({
    router: {
        patch: (url: string, data: unknown, options: Record<string, unknown>) => routerCalls.push({ method: 'patch', url, data, options }),
        delete: (url: string, options: Record<string, unknown>) => routerCalls.push({ method: 'delete', url, data: null, options }),
    },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            clearErrors: () => (form.errors = {}),
            patch: (url: string, options: Record<string, unknown>) => formCalls.push({ method: 'patch', url, options }),
            post: (url: string, options: Record<string, unknown>) => formCalls.push({ method: 'post', url, options }),
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string, replace?: Record<string, string>) => (replace?.name ? `${key}:${replace.name}` : key),
    transChoice: (key: string, count: number) => `${key}:${count}`,
}));

// Dialogs render in place, open or not, so the test can reach their buttons.
const { passThrough } = vi.hoisted(() => ({ passThrough: { template: '<div><slot /></div>' } }));
vi.mock('@/components/ui/dialog', () => ({
    Dialog: { props: ['open'], template: '<div v-if="open" data-dialog><slot /></div>' },
    DialogContent: passThrough,
    DialogHeader: passThrough,
    DialogTitle: passThrough,
    DialogFooter: passThrough,
}));
vi.mock('@/components/ui/alert-dialog', () => ({
    AlertDialog: { props: ['open'], template: '<div v-if="open" data-alert><slot /></div>' },
    AlertDialogContent: passThrough,
    AlertDialogHeader: passThrough,
    AlertDialogTitle: passThrough,
    AlertDialogDescription: passThrough,
    AlertDialogFooter: passThrough,
    AlertDialogCancel: { template: '<button type="button"><slot /></button>' },
    AlertDialogAction: { template: '<button type="button"><slot /></button>' },
}));

vi.stubGlobal('route', (name: string, params?: Record<string, unknown>) => `/${name}${params ? `/${Object.values(params).join('/')}` : ''}`);

import GroupBookingTypesList from './GroupBookingTypesList.vue';

const type = (id: number, name: string, active = true) => ({ id, name, ratePerVisitor: '5.00', ratePerDocentHour: '0.00', active, sortOrder: id });

const mountList = () =>
    mount(GroupBookingTypesList, {
        props: { types: [type(1, 'Tour Free'), type(2, 'Tour Paid'), type(3, 'Old Rate', false)], groupSlug: 'docents' },
    });

const button = (wrapper: ReturnType<typeof mountList>, text: string) => {
    const found = wrapper.findAll('button').find((candidate) => candidate.text() === text);
    if (!found) throw new Error(`No button "${text}"`);

    return found;
};

beforeEach(() => {
    routerCalls.length = 0;
    formCalls.length = 0;
});

describe('GroupBookingTypesList', () => {
    it('lists the active types and folds the retired ones under Show N retired', async () => {
        const wrapper = mountList();

        expect(wrapper.text()).toContain('Tour Free');
        expect(wrapper.text()).toContain('Tour Paid');
        expect(wrapper.text()).not.toContain('Old Rate');

        await button(wrapper, 'group.booking_types.show_retired:1').trigger('click');

        expect(wrapper.text()).toContain('Old Rate');
    });

    it('says list changes save as you make them', () => {
        expect(mountList().text()).toContain('group.booking_types.saves_as_you_go');
    });

    it('never submits the surrounding form: every button is a plain button', async () => {
        const wrapper = mountList();
        await button(wrapper, 'group.booking_types.show_retired:1').trigger('click');

        for (const candidate of wrapper.findAll('button')) {
            expect(candidate.attributes('type')).toBe('button');
        }
    });

    it('gives each row one Edit button', () => {
        const edits = mountList()
            .findAll('button')
            .filter((candidate) => candidate.text() === 'group.booking_types.edit');

        expect(edits).toHaveLength(2);
    });

    it('reorders the active types, keeping the retired ones last, and keeps the page state', async () => {
        const wrapper = mountList();
        const down = wrapper
            .findAll('button')
            .find((candidate) => candidate.attributes('aria-label') === 'group.booking_types.move_down_named:Tour Free');
        await down!.trigger('click');

        expect(routerCalls).toHaveLength(1);
        expect(routerCalls[0].url).toBe('/groups.booking-types.reorder/docents');
        expect(routerCalls[0].data).toEqual({ ids: [2, 1, 3] });
        expect(routerCalls[0].options.preserveState).toBe(true);
    });

    it('retires a type from its Edit dialog and keeps the page state', async () => {
        const wrapper = mountList();
        await wrapper
            .findAll('button')
            .find((candidate) => candidate.text() === 'group.booking_types.edit')!
            .trigger('click');
        await button(wrapper, 'group.booking_types.retire').trigger('click');

        expect(routerCalls[0].url).toBe('/booking-types.update/1');
        expect(routerCalls[0].data).toEqual({ active: false });
        expect(routerCalls[0].options.preserveState).toBe(true);
    });

    it('saves an edited name and rates and keeps the page state', async () => {
        const wrapper = mountList();
        await wrapper
            .findAll('button')
            .find((candidate) => candidate.text() === 'group.booking_types.edit')!
            .trigger('click');
        await wrapper.find('form').trigger('submit');

        expect(formCalls[0].url).toBe('/booking-types.update/1');
        expect(formCalls[0].options.preserveState).toBe(true);
    });

    it('restores a retired type from its Edit dialog', async () => {
        const wrapper = mountList();
        await button(wrapper, 'group.booking_types.show_retired:1').trigger('click');
        const edits = wrapper.findAll('button').filter((candidate) => candidate.text() === 'group.booking_types.edit');
        await edits[2].trigger('click');
        await button(wrapper, 'group.booking_types.restore').trigger('click');

        expect(routerCalls[0].data).toEqual({ active: true });
        expect(routerCalls[0].options.preserveState).toBe(true);
    });
});
