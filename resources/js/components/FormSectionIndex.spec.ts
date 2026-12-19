// The shared section index (#1073): the first section is current before any scroll, a click
// marks its entry at once, error dots stay, and fewer than three sections render no index.
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FormSectionIndex from './FormSectionIndex.vue';

const SECTIONS = [
    { id: 'identity', title: 'Identity' },
    { id: 'listing', title: 'Listing', hasError: true },
    { id: 'dates', title: 'Dates' },
];
const mountIndex = (sections = SECTIONS, minSections?: number) =>
    mount(FormSectionIndex, { props: { sections, label: 'Sections', errorLabel: 'Has a problem', minSections } });
const currentEntries = (wrapper: ReturnType<typeof mountIndex>) => wrapper.findAll('a[aria-current="location"]').map((a) => a.text());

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
        const dots = mountIndex().findAll('[aria-label="Has a problem"]');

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
