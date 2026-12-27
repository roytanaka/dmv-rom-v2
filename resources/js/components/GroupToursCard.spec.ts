// Group Settings › Tours card (#1255): Add a tour at the top opens a dialog, active tours list
// first and retired tours after them under "Retired", and the arrows move a tour within its own
// part while the reorder still sends one full id list (active, then retired).
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

const routerCalls: { method: string; url: string; data: unknown }[] = [];
const formCalls: { method: string; url: string; data: unknown }[] = [];

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: {
        patch: (url: string, data: unknown) => routerCalls.push({ method: 'patch', url, data }),
        delete: (url: string) => routerCalls.push({ method: 'delete', url, data: null }),
    },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            clearErrors: () => (form.errors = {}),
            reset: () => Object.assign(form, initial),
            patch: (url: string) => formCalls.push({ method: 'patch', url, data: { ...form } }),
            post: (url: string) => formCalls.push({ method: 'post', url, data: { name: (form as Record<string, unknown>).name } }),
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string) => key,
}));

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

vi.stubGlobal('route', (name: string) => `/${name}`);

import GroupToursCard, { type SettingsTour } from './GroupToursCard.vue';

const tour = (id: number, name: string, active: boolean, sortOrder: number): SettingsTour => ({
    id,
    name,
    active,
    openToAll: false,
    sortOrder,
    shiftKindIds: [],
});

// The server's order: sort_order, whatever the status.
const tours = [tour(1, 'Highlights', true, 0), tour(2, 'Old dinosaurs', false, 1), tour(3, 'Egypt', true, 2), tour(4, 'Old China', false, 3)];

const mountCard = () =>
    mount(GroupToursCard, { props: { tours, shiftKinds: [], groupSlug: 'docents' }, global: { mocks: { route: (name: string) => `/${name}` } } });

const names = (wrapper: ReturnType<typeof mountCard>, part: string) => wrapper.findAll(`[data-part="${part}"] li a`).map((link) => link.text());
const arrows = (wrapper: ReturnType<typeof mountCard>, part: string, label: string) =>
    wrapper.findAll(`[data-part="${part}"] li`).map((row) => row.find(`button[aria-label="${label}"]`));

describe('Group Settings › Tours card', () => {
    beforeEach(() => {
        routerCalls.length = 0;
        formCalls.length = 0;
    });

    it('lists active tours first, then retired tours under a Retired label', () => {
        const wrapper = mountCard();

        expect(names(wrapper, 'active')).toEqual(['Highlights', 'Egypt']);
        expect(names(wrapper, 'retired')).toEqual(['Old dinosaurs', 'Old China']);
        expect(wrapper.find('[data-part="retired"] h3').text()).toBe('group.tours.retired_heading');
        expect(wrapper.find('[data-part="active"] h3').exists()).toBe(false);
    });

    it('gives the first tour of each part no up arrow and the last no down arrow', () => {
        const wrapper = mountCard();

        for (const part of ['active', 'retired']) {
            const ups = arrows(wrapper, part, 'group.tours.move_up');
            const downs = arrows(wrapper, part, 'group.tours.move_down');
            expect(ups.map((button) => button.attributes('disabled') !== undefined)).toEqual([true, false]);
            expect(downs.map((button) => button.attributes('disabled') !== undefined)).toEqual([false, true]);
        }
    });

    it('moves a tour within its part and sends active ids, then retired ids', async () => {
        const wrapper = mountCard();

        await arrows(wrapper, 'active', 'group.tours.move_down')[0].trigger('click');
        expect(routerCalls.at(-1)).toEqual({ method: 'patch', url: '/groups.tours.reorder', data: { ids: [3, 1, 2, 4] } });

        await arrows(wrapper, 'retired', 'group.tours.move_up')[1].trigger('click');
        expect(routerCalls.at(-1)).toEqual({ method: 'patch', url: '/groups.tours.reorder', data: { ids: [1, 3, 4, 2] } });
    });

    it('opens the Add a tour dialog from the button at the top and adds the tour', async () => {
        const wrapper = mountCard();
        const addButton = wrapper.findAll('button').find((button) => button.text() === 'group.tours.add_label');

        expect(wrapper.find('[data-dialog]').exists()).toBe(false);
        expect(addButton).toBeDefined();
        // The button comes before the list.
        expect(wrapper.html().indexOf('group.tours.add_label')).toBeLessThan(wrapper.html().indexOf('Highlights'));

        await addButton!.trigger('click');
        const dialog = wrapper.find('[data-dialog]');
        expect(dialog.exists()).toBe(true);

        await dialog.find('#new-tour').setValue('Korea');
        await dialog.find('form').trigger('submit');
        expect(formCalls.at(-1)).toEqual({ method: 'post', url: '/groups.tours.store', data: { name: 'Korea' } });
    });
});
