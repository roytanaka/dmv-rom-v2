// Closing the Beta banner (#1243): only where the layout allows it, and focus lands on the page.
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import BetaBanner from './BetaBanner.vue';

const post = vi.hoisted(() => vi.fn());

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));
vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { betaBanner: { faqHref: '/help/beta-faq' } } }),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post },
}));

const inPage = (closable: boolean) =>
    mount(
        { components: { BetaBanner }, template: `<main><BetaBanner ${closable ? 'closable' : ''} /><p>Page</p></main>` },
        { attachTo: document.body },
    );

describe('BetaBanner', () => {
    beforeEach(() => {
        post.mockReset();
        vi.stubGlobal('route', (name: string) => name);
    });

    it('has no close button unless the layout allows it', () => {
        const wrapper = inPage(false);

        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.get('a').attributes('href')).toBe('/help/beta-faq');
        wrapper.unmount();
    });

    it('closes without a scroll and moves focus to the page content', async () => {
        const wrapper = inPage(true);
        const button = wrapper.get('button');
        expect(button.attributes('aria-label')).toBe('beta.banner.close');

        await button.trigger('click');

        const [url, , options] = post.mock.calls[0];
        expect(url).toBe('beta-banner.close');
        expect(options.preserveScroll).toBe(true);
        options.onSuccess();
        expect(document.activeElement).toBe(wrapper.element);
        wrapper.unmount();
    });
});
