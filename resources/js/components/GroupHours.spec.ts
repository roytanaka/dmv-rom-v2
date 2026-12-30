// Group Hours tab › entry result (#435): the month the Member submitted says whether the entry
// was recorded or changed nothing, since a no-op moves no number on the page.
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, reactive } from 'vue';

type HoursEntry = { year_month: string; recorded: boolean } | null;
const props = reactive({ locale: 'en', timezone: 'America/Toronto', flash: { hoursEntry: null as HoursEntry } });

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props }),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    useForm: (initial: Record<string, unknown>) => reactive({ ...initial, errors: {}, processing: false, post: vi.fn(), reset: vi.fn() }),
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));

vi.stubGlobal('route', (name: string) => `/${name}`);

import GroupHours from './GroupHours.vue';

const month = (year_month: string, iso: string) => ({
    year_month,
    month: iso,
    extra_hours: 0,
    extra_interactions: 0,
    updated_at: null,
});

const mountTab = () =>
    mount(GroupHours, {
        props: {
            hours: { months: [month('202612', '2026-12-01'), month('202611', '2026-11-01')], records: [] },
            canEnter: true,
            canViewReports: false,
            groupSlug: 'docents',
        },
    });

// The status text under each month's form, in page order; empty when the month shows none.
const statuses = (tab: ReturnType<typeof mountTab>) =>
    tab.findAll('form').map((form) => {
        const status = form.find('[role="status"]');
        return status.exists() ? status.text() : '';
    });

describe('Group Hours entry result', () => {
    beforeEach(() => {
        props.flash.hoursEntry = null;
    });

    it('says nothing before an entry', () => {
        expect(statuses(mountTab())).toEqual(['', '']);
    });

    it('says the entry was recorded, on the submitted month alone', () => {
        props.flash.hoursEntry = { year_month: '202611', recorded: true };

        expect(statuses(mountTab())).toEqual(['', 'hours.entry.recorded']);
    });

    it('says nothing changed after a no-op', () => {
        props.flash.hoursEntry = { year_month: '202612', recorded: false };

        expect(statuses(mountTab())).toEqual(['hours.entry.unchanged', '']);
    });

    it('replaces the message when a second entry comes back', async () => {
        props.flash.hoursEntry = { year_month: '202612', recorded: false };
        const tab = mountTab();

        props.flash.hoursEntry = { year_month: '202611', recorded: true };
        await nextTick();

        expect(statuses(tab)).toEqual(['', 'hours.entry.recorded']);
    });
});
