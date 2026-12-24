// The shared section index (#1073): the first section is current before any scroll, a click
// marks its entry at once, error dots stay, and fewer than three sections render no index.
// Below `lg` (#1242) a line names the current section and its place, and opens the same list.
import { enableAutoUnmount, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, type PropType } from 'vue';
import FormSectionIndex from './FormSectionIndex.vue';

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string, replace: Record<string, string> = {}) => [key, ...Object.values(replace)].join(' '),
}));

const SECTIONS = [
    { id: 'identity', title: 'Identity' },
    { id: 'listing', title: 'Listing', hasError: true },
    { id: 'dates', title: 'Dates' },
];
const mountIndex = (sections = SECTIONS, minSections?: number) =>
    mount(FormSectionIndex, { props: { sections, label: 'Sections', errorLabel: 'Has a problem', minSections } });
const currentEntries = (wrapper: ReturnType<typeof mountIndex>) => wrapper.findAll('a[aria-current="location"]').map((a) => a.text());

const nextFrame = () => new Promise((resolve) => requestAnimationFrame(resolve));

enableAutoUnmount(afterEach);
afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

describe('FormSectionIndex', () => {
    it('marks the first section as the current location before any scroll', () => {
        expect(currentEntries(mountIndex())).toEqual(['Identity']);
    });

    it('marks a clicked entry at once', async () => {
        const wrapper = mountIndex();
        await wrapper.findAll('a')[2].trigger('click');

        expect(currentEntries(wrapper)).toEqual(['Dates']);
    });

    it('keeps the error dot on a section with a validation error', () => {
        const dots = mountIndex().findAll('li [aria-label="Has a problem"]');

        expect(dots).toHaveLength(1);
        expect(dots[0].element.parentElement?.textContent?.trim()).toBe('Listing');
    });

    it('renders no index for fewer than three sections', () => {
        expect(mountIndex(SECTIONS.slice(0, 2)).find('nav').exists()).toBe(false);
    });

    it('renders an index for two sections on a page that asks for one', () => {
        expect(mountIndex(SECTIONS.slice(0, 2), 2).find('nav').exists()).toBe(true);
    });
});

describe('FormSectionIndex below lg', () => {
    // On a page with the sections it links to, so a jump has somewhere to go.
    const mountOnPage = (sections = SECTIONS, minSections?: number) => {
        document.body.innerHTML = `<div id="app"></div>${sections.map(({ id }) => `<div id="${id}"></div>`).join('')}<button id="other"></button>`;

        return mount(FormSectionIndex, {
            attachTo: '#app',
            props: { sections, label: 'Sections', errorLabel: 'Has a problem', minSections },
        });
    };
    const line = (wrapper: ReturnType<typeof mountOnPage>) => wrapper.get('button');
    const isOpen = (wrapper: ReturnType<typeof mountOnPage>) => line(wrapper).attributes('aria-expanded') === 'true';

    it('names the current section and its place, and follows a pick', async () => {
        const wrapper = mountOnPage();
        expect(line(wrapper).text()).toContain('Identity');
        expect(line(wrapper).text()).toContain('forms.section_place 1 3');

        await wrapper.findAll('a')[2].trigger('click');
        expect(line(wrapper).text()).toContain('Dates');
        expect(line(wrapper).text()).toContain('forms.section_place 3 3');
    });

    it('opens and closes the full list, even with two sections', async () => {
        const wrapper = mountOnPage(SECTIONS.slice(0, 2), 2);
        expect(isOpen(wrapper)).toBe(false);

        await line(wrapper).trigger('click');
        expect(isOpen(wrapper)).toBe(true);
        const list = document.getElementById(line(wrapper).attributes('aria-controls') ?? '');
        expect(list?.querySelectorAll('a')).toHaveLength(2);

        await line(wrapper).trigger('click');
        expect(isOpen(wrapper)).toBe(false);
    });

    it('closes on a pick and moves focus to the section', async () => {
        const wrapper = mountOnPage();
        await line(wrapper).trigger('click');
        await wrapper.findAll('a')[1].trigger('click');

        expect(isOpen(wrapper)).toBe(false);
        expect(document.activeElement?.id).toBe('listing');
    });

    it('closes on Escape and returns focus to the line', async () => {
        const wrapper = mountOnPage();
        await line(wrapper).trigger('click');
        wrapper.findAll('a')[1].element.focus();
        await wrapper.findAll('a')[1].trigger('keydown', { key: 'Escape' });

        expect(isOpen(wrapper)).toBe(false);
        expect(document.activeElement).toBe(line(wrapper).element);
    });

    it('closes on a tap outside, not on a tap in the list', async () => {
        const wrapper = mountOnPage();
        await line(wrapper).trigger('click');
        await wrapper.get('ul').trigger('pointerdown');
        expect(isOpen(wrapper)).toBe(true);

        document.getElementById('other')?.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        await wrapper.vm.$nextTick();
        expect(isOpen(wrapper)).toBe(false);
    });

    it('closes when focus leaves the index', async () => {
        const wrapper = mountOnPage();
        await line(wrapper).trigger('click');
        wrapper.findAll('a')[0].element.focus();
        await wrapper.vm.$nextTick();
        expect(isOpen(wrapper)).toBe(true);

        document.getElementById('other')?.focus();
        await wrapper.vm.$nextTick();
        expect(isOpen(wrapper)).toBe(false);
    });

    it('shows a problem in another section on the line, with that section named', async () => {
        const wrapper = mountOnPage();
        expect(line(wrapper).get('[role="img"]').attributes('aria-label')).toBe('forms.problem_in Listing');

        // In the section itself the dot sits beside the name instead.
        await wrapper.findAll('a')[1].trigger('click');
        expect(
            line(wrapper)
                .findAll('[role="img"]')
                .map((dot) => dot.attributes('aria-label')),
        ).toEqual(['Has a problem']);
    });

    it('holds a picked entry at the bottom of the page until the reader scrolls', async () => {
        const wrapper = mountOnPage();
        const root = document.documentElement;
        vi.spyOn(root, 'scrollHeight', 'get').mockReturnValue(window.innerHeight + 500);
        const scrollY = vi.spyOn(window, 'scrollY', 'get').mockReturnValue(500);

        await wrapper.findAll('a')[1].trigger('click');
        // The jump's own scroll event and its end arrive before the next frame.
        window.dispatchEvent(new Event('scroll'));
        window.dispatchEvent(new Event('scrollend'));
        await nextFrame();
        // A browser bar that slides away resizes the page; it does not move it.
        window.dispatchEvent(new Event('resize'));
        await nextFrame();
        await nextFrame();
        expect(currentEntries(wrapper)).toEqual(['Listing']);

        scrollY.mockReturnValue(400);
        window.dispatchEvent(new Event('scroll'));
        await nextFrame();
        await nextFrame();
        scrollY.mockReturnValue(500);
        window.dispatchEvent(new Event('scroll'));
        await nextFrame();
        await nextFrame();
        expect(currentEntries(wrapper)).toEqual(['Dates']);
    });

    it('marks a new first section when one is added above the current one', async () => {
        // A Group with only past meetings gets its first upcoming one, saved without a page load.
        const Page = defineComponent({
            props: { sections: { type: Array as PropType<typeof SECTIONS>, required: true } },
            setup: (props) => () => [
                h(FormSectionIndex, { sections: props.sections, label: 'Sections', errorLabel: 'Has a problem', minSections: 2 }),
                props.sections.map(({ id }) => h('section', { id, key: id })),
            ],
        });
        document.body.innerHTML = '<div id="app"></div>';
        const wrapper = mount(Page, { attachTo: '#app', props: { sections: SECTIONS.slice(1, 2) } });
        await wrapper.setProps({ sections: SECTIONS.slice(0, 2) });
        await wrapper.vm.$nextTick();

        expect(wrapper.findAll('a[aria-current="location"]').map((a) => a.text())).toEqual(['Identity']);
    });
});
