// The current Group in the side nav (#1243): highlighted on all of its pages, one row at a time.
import type { RailNode } from '@/chrome/types';
import { SidebarProvider } from '@/components/ui/sidebar';
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { h, nextTick, reactive } from 'vue';
import NavRailItem from './NavRailItem.vue';

const page = reactive({ url: '/', props: { sidebarOpen: true, rail: {} as Record<string, unknown> } });

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));
vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const docents = (root = '/groups'): RailNode => ({
    name: 'Docents',
    groupId: 'docents',
    href: `${root}/docents`,
    children: [{ name: 'Vetting', groupId: 'docents-vetting', href: `${root}/docents-vetting` }],
});

const at = async (url: string, items: RailNode[] = [docents()]) => {
    page.url = url;
    page.props.rail = { myGroups: { labelKey: 'nav.my_groups', items } };

    const wrapper = mount(SidebarProvider, { slots: { default: () => items.map((item) => h(NavRailItem, { item })) } });
    // An open parent shows its sub-groups a tick after it mounts.
    await nextTick();

    return wrapper;
};

// Each highlighted link, with its aria-current.
const current = (wrapper: Awaited<ReturnType<typeof at>>) =>
    wrapper.findAll('a[data-active="true"]').map((link) => [link.text(), link.attributes('aria-current')]);

describe('NavRailItem', () => {
    it('highlights the Group on its Overview', async () => {
        expect(current(await at('/groups/docents'))).toEqual([['Docents', 'page']]);
    });

    it('keeps it highlighted on its inner pages', async () => {
        expect(current(await at('/groups/docents/roster?sort=name'))).toEqual([['Docents', 'true']]);
        expect(current(await at('/groups/docents/scheduling/2'))).toEqual([['Docents', 'true']]);
    });

    it('highlights only the sub-group on a sub-group page, under its open parent', async () => {
        const wrapper = await at('/groups/docents-vetting/meetings');

        expect(current(wrapper)).toEqual([['Vetting', 'true']]);
        const parent = wrapper.get('a[href="/groups/docents"]');
        expect(parent.classes()).toContain('font-medium');
        expect(parent.attributes('aria-current')).toBeUndefined();
    });

    it('highlights the Group on its French pages', async () => {
        const items = [docents('/fr/groupes')];

        expect(current(await at('/fr/groupes/docents', items))).toEqual([['Docents', 'page']]);
        expect(current(await at('/fr/groupes/docents/membres', items))).toEqual([['Docents', 'true']]);
    });

    it('highlights the longest address when one row sits under another', async () => {
        const items: RailNode[] = [
            { labelKey: 'Members', href: '/officer/members' },
            { labelKey: 'Emergency', href: '/officer/members/emergency' },
        ];

        expect(current(await at('/officer/members/emergency', items))).toEqual([['Emergency', 'page']]);
        expect(current(await at('/officer/members/12', items))).toEqual([['Members', 'true']]);
    });

    it('highlights nothing on a page outside the side nav', async () => {
        expect(current(await at('/groups/docents-council'))).toEqual([]);
    });
});
