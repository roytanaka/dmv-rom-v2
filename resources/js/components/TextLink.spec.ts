// Which links leave the app (#1244): a new tab with the icon and the hidden text, or the same tab.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import TextLink from './TextLink.vue';

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));
vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a data-inertia :href="href"><slot /></a>' },
}));

const link = (props: { href: string; external?: boolean }) => mount(TextLink, { props, slots: { default: 'Visit' } });

describe('TextLink', () => {
    it('opens a web address on another host in a new tab, with the icon and the hidden text', () => {
        const wrapper = link({ href: 'https://www.rom.on.ca/en' });

        expect(wrapper.attributes()).toMatchObject({ href: 'https://www.rom.on.ca/en', target: '_blank', rel: 'noopener noreferrer' });
        expect(wrapper.attributes('data-inertia')).toBeUndefined();
        expect(wrapper.find('svg').attributes('aria-hidden')).toBe('true');
        expect(wrapper.get('.sr-only').text()).toBe('links.new_tab');
    });

    it('keeps a link inside the app in the same tab with no icon', () => {
        for (const href of ['/groups/docents', `${window.location.origin}/groups/docents`]) {
            const wrapper = link({ href });

            expect(wrapper.attributes('data-inertia')).toBeDefined();
            expect(wrapper.attributes('target')).toBeUndefined();
            expect(wrapper.find('svg').exists()).toBe(false);
            expect(wrapper.text()).toBe('Visit');
        }
    });

    it('keeps an anchor a plain link', () => {
        const wrapper = link({ href: '#past' });

        expect(wrapper.attributes('data-inertia')).toBeUndefined();
        expect(wrapper.attributes('target')).toBeUndefined();
        expect(wrapper.find('svg').exists()).toBe(false);
    });

    it('treats an in-app address as external when told to', () => {
        const wrapper = link({ href: '/meeting-files/1/download', external: true });

        expect(wrapper.attributes()).toMatchObject({ href: '/meeting-files/1/download', target: '_blank' });
        expect(wrapper.attributes('data-inertia')).toBeUndefined();
        expect(wrapper.find('svg').exists()).toBe(true);
        expect(wrapper.text()).toContain('links.new_tab');
    });
});
