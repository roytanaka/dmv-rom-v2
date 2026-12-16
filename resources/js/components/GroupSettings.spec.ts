// Group Settings › Shift kinds (#1077, spec #1071): a save-as-you-go list inside the one form. Each
// row has one Edit (rename, retire or reinstate, off-site) in a dialog; retired kinds fold under
// "Show N retired"; a list action keeps the page's unsaved switch changes.
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

type Options = { preserveState?: boolean; onSuccess?: () => void };
const visits: { method: string; url: string; data: unknown; options: Options }[] = [];

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { locale: 'en' } }),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: {
        patch: (url: string, data: unknown, options: Options) => visits.push({ method: 'patch', url, data, options }),
        post: (url: string, data: unknown, options: Options) => visits.push({ method: 'post', url, data, options }),
    },
    useForm: (initial: Record<string, unknown>) => {
        let defaults = { ...initial };
        const data = () => Object.fromEntries(Object.keys(initial).map((key) => [key, (form as Record<string, unknown>)[key]]));
        const submit = (method: string) => (url: string, options: Options) => {
            visits.push({ method, url, data: data(), options });
            options.onSuccess?.();
        };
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
            patch: submit('patch'),
            post: submit('post'),
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string, replace?: Record<string, string>) => (replace?.name ? `${key}:${replace.name}` : key),
    transChoice: (key: string, count: number) => `${key}:${count}`,
}));

vi.stubGlobal('route', (name: string) => `/${name}`);

import GroupSettings from './GroupSettings.vue';

const kinds = [
    { id: 1, name: 'Gallery tour', active: true, offSite: false, sortOrder: 0, tours: [] },
    { id: 2, name: 'Old desk', active: false, offSite: false, sortOrder: 1, tours: [] },
    { id: 3, name: 'School tour', active: true, offSite: false, sortOrder: 2, tours: [] },
];

const mountSettings = (overrides: Record<string, unknown> = {}) =>
    mount(GroupSettings, {
        attachTo: document.body,
        props: {
            runsScheduling: true,
            reminders: { enabled: false, leadDays: 3 },
            canManageReminders: true,
            emptyDesk: null,
            canManageEmptyDesk: false,
            selfServe: null,
            canManageSelfServe: false,
            audiences: null,
            canManageAudiences: false,
            shiftKinds: kinds,
            canManageShiftKinds: true,
            tours: null,
            canManageTours: false,
            tourRules: null,
            canManageTourRules: false,
            bookings: null,
            canManageBookings: false,
            subGroupsHref: null,
            lastChanged: null,
            groupSlug: 'docents',
            ...overrides,
        },
    });

const button = (text: string) => [...document.querySelectorAll('button')].find((b) => b.textContent?.trim() === text);
const shiftKindsSection = () => document.getElementById('shift-kinds');

describe('Group Settings › Shift kinds', () => {
    beforeEach(() => {
        visits.length = 0;
    });
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('folds retired kinds under "Show N retired" and shows them on request', async () => {
        const wrapper = mountSettings();

        expect(shiftKindsSection()?.textContent).toContain('Gallery tour');
        expect(shiftKindsSection()?.textContent).not.toContain('Old desk');

        button('group.scheduling_panel.shift_kinds.show_retired:1')?.click();
        await flushPromises();

        expect(shiftKindsSection()?.textContent).toContain('Old desk');
        wrapper.unmount();
    });

    it('renames a kind in its Edit dialog and keeps an unsaved switch change', async () => {
        const wrapper = mountSettings();
        const reminders = () => document.getElementById('reminders-enabled');

        reminders()?.click();
        await flushPromises();
        expect(reminders()?.getAttribute('aria-pressed')).toBe('true');

        (shiftKindsSection()?.querySelectorAll('button') ?? []).forEach((b) => {
            if (b.getAttribute('aria-label') === 'group.scheduling_panel.shift_kinds.edit_title:Gallery tour') b.click();
        });
        await flushPromises();

        const name = document.getElementById('shift-kind-name') as HTMLInputElement;
        name.value = 'Highlights tour';
        name.dispatchEvent(new Event('input'));
        await flushPromises();
        button('group.scheduling_panel.save')?.click();
        await flushPromises();

        expect(visits).toEqual([
            expect.objectContaining({
                method: 'patch',
                url: '/shift-kinds.update',
                data: { name: 'Highlights tour', off_site: false },
                options: expect.objectContaining({ preserveState: true }),
            }),
        ]);
        expect(reminders()?.getAttribute('aria-pressed')).toBe('true');
        wrapper.unmount();
    });

    it('retires a kind from its Edit dialog', async () => {
        const wrapper = mountSettings();

        (shiftKindsSection()?.querySelectorAll('button') ?? []).forEach((b) => {
            if (b.getAttribute('aria-label') === 'group.scheduling_panel.shift_kinds.edit_title:School tour') b.click();
        });
        await flushPromises();
        button('group.scheduling_panel.shift_kinds.retire')?.click();
        await flushPromises();

        expect(visits).toEqual([
            expect.objectContaining({
                url: '/shift-kinds.update',
                data: { active: false },
                options: expect.objectContaining({ preserveState: true }),
            }),
        ]);
        wrapper.unmount();
    });

    it('moves a kind past a retired one', async () => {
        const wrapper = mountSettings();

        (shiftKindsSection()?.querySelectorAll('button') ?? []).forEach((b) => {
            if (b.getAttribute('aria-label') === 'group.scheduling_panel.shift_kinds.move_down_named:Gallery tour') b.click();
        });
        await flushPromises();

        expect(visits).toEqual([
            expect.objectContaining({
                url: '/groups.shift-kinds.reorder',
                data: { ids: [3, 2, 1] },
                options: expect.objectContaining({ preserveState: true }),
            }),
        ]);
        wrapper.unmount();
    });
});

describe('Group Settings › Sub-groups', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('is the last section, in the index, linking to DMV Settings', () => {
        const wrapper = mountSettings({ subGroupsHref: '/dmv-settings?group=docents' });

        const sections = [...document.querySelectorAll('[id="emails-to-members"], [id="shift-kinds"], [id="sub-groups"]')].map((el) => el.id);
        expect(sections).toEqual(['emails-to-members', 'shift-kinds', 'sub-groups']);
        expect(document.getElementById('sub-groups')?.querySelector('a')?.getAttribute('href')).toBe('/dmv-settings?group=docents');

        const index = [...document.querySelectorAll('nav a')].map((a) => a.getAttribute('href'));
        expect(index).toEqual(['#emails-to-members', '#shift-kinds', '#sub-groups']);
        wrapper.unmount();
    });

    it('is the only section for a Chair of a Group that does not run scheduling', () => {
        const wrapper = mountSettings({ runsScheduling: false, subGroupsHref: '/dmv-settings?group=docents' });

        expect(document.getElementById('sub-groups')).not.toBeNull();
        expect(document.querySelectorAll('nav a')).toHaveLength(0);
        expect(wrapper.text()).not.toContain('group.settings_form.save_changes');
        wrapper.unmount();
    });
});
