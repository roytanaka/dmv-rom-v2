// Saved HTML (#1244): the external link rule on the links that people typed.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import SavedHtml from './SavedHtml.vue';

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));

const show = (html: string) => mount(SavedHtml, { props: { html } });

describe('SavedHtml', () => {
    it('opens an external link in a new tab, with the icon and the hidden text', () => {
        const wrapper = show('<p>See <a href="https://www.rom.on.ca/en">the <b>ROM</b></a> today.</p>');
        const link = wrapper.get('a');

        expect(link.attributes()).toMatchObject({ href: 'https://www.rom.on.ca/en', target: '_blank', rel: 'noopener noreferrer' });
        expect(link.findAll('svg')).toHaveLength(1);
        expect(link.get('.sr-only').text()).toBe('links.new_tab');
        expect(link.get('b').text()).toBe('ROM');
    });

    it('leaves internal, anchor and mailto links, and the text around links, as saved', () => {
        const html =
            `<p>One <a href="/news">news</a>, <a href="${window.location.origin}/news">full</a>, ` +
            '<a href="#top">top</a>, <a href="mailto:office@example.test">write</a> &amp; <em>end</em>.</p>';

        expect(show(html).element.innerHTML).toBe(html);
    });

    it('leaves the text around an external link as saved', () => {
        const wrapper = show('<p>Before <a href="https://a.test">https://a.test</a> after.</p>');

        wrapper.get('a').element.remove();
        expect(wrapper.element.innerHTML).toBe('<p>Before  after.</p>');
    });

    it('applies the rule again when the HTML changes, and marks each link once', async () => {
        const wrapper = show('<a href="https://a.test">A</a>');

        await wrapper.setProps({ html: '<a href="https://b.test">B</a><a href="https://c.test">C</a>' });
        expect(wrapper.findAll('a[target="_blank"]')).toHaveLength(2);
        expect(wrapper.findAll('svg')).toHaveLength(2);
    });

    it('passes its attributes to the element that holds the HTML', () => {
        const wrapper = mount(SavedHtml, { props: { html: '<p>Hi</p>' }, attrs: { id: 'post-1-body', class: 'prose' } });

        expect(wrapper.element.outerHTML).toBe('<div id="post-1-body" class="prose"><p>Hi</p></div>');
    });
});
