// The report loading state (#1254): a report chip or tab marks the report busy while its visit
// runs, shows its own spinner, and clears on finish and on error. Driven through ReportChip and
// ReportBusy with Inertia's Link stood in by one that hands back its visit events.
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import ReportBusy from '../components/ReportBusy.vue';
import ReportChip from '../components/ReportChip.vue';
import { useReportLoading } from './useReportLoading';

type VisitEvents = { onStart: () => void; onFinish: () => void; onError: () => void; onCancel: () => void };

const links = vi.hoisted(() => new Map<string, VisitEvents>());

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));
vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Link: defineComponent({
            props: ['href', 'onStart', 'onFinish', 'onError', 'onCancel'],
            setup(props, { slots }) {
                links.set(props.href, props as unknown as VisitEvents);

                return () => h('a', { href: props.href }, slots.default?.());
            },
        }),
    };
});

const page = () =>
    mount(
        defineComponent({
            setup: () => () => [
                h(ReportChip, { href: '/report?fy=2026', active: true }, () => 'Fiscal 2026'),
                h(ReportChip, { href: '/report?fy=2025' }, () => 'Fiscal 2025'),
                h(ReportBusy, null, () => h('table')),
            ],
        }),
    );

const busyWrapper = (wrapper: ReturnType<typeof page>) => wrapper.get('table').element.parentElement!;

describe('useReportLoading', () => {
    afterEach(() => {
        links.get('/report?fy=2025')?.onFinish();
        links.clear();
    });

    it('is idle until a report visit starts', () => {
        const wrapper = page();

        expect(useReportLoading().busy.value).toBe(false);
        expect(wrapper.find('svg').exists()).toBe(false);
        expect(busyWrapper(wrapper).getAttribute('aria-busy')).toBeNull();
        expect(wrapper.get('[aria-live="polite"]').text()).toBe('');
    });

    it('is busy while a visit runs: the clicked chip spins and the table is dimmed and marked busy', async () => {
        const wrapper = page();

        links.get('/report?fy=2025')!.onStart();
        await wrapper.vm.$nextTick();

        const [current, picked] = wrapper.findAll('a');
        expect(picked.find('svg').exists()).toBe(true);
        expect(current.find('svg').exists()).toBe(false);
        expect(busyWrapper(wrapper).getAttribute('aria-busy')).toBe('true');
        expect(busyWrapper(wrapper).classList.contains('opacity-50')).toBe(true);
        expect(wrapper.get('[aria-live="polite"]').text()).toBe('hours.report_loading');
    });

    it('clears when the visit finishes', async () => {
        const wrapper = page();
        const visit = links.get('/report?fy=2025')!;

        visit.onStart();
        visit.onFinish();
        await wrapper.vm.$nextTick();

        expect(useReportLoading().busy.value).toBe(false);
        expect(wrapper.find('svg').exists()).toBe(false);
        expect(busyWrapper(wrapper).getAttribute('aria-busy')).toBeNull();
    });

    it('clears when the visit fails', async () => {
        const wrapper = page();
        const visit = links.get('/report?fy=2025')!;

        visit.onStart();
        visit.onError();
        await wrapper.vm.$nextTick();

        expect(useReportLoading().busy.value).toBe(false);
        expect(wrapper.get('[aria-live="polite"]').text()).toBe('');
    });
});
