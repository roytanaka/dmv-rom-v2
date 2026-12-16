// The shared Save bar (#1072): Discard only where the page offers it; a read-only viewer sees no buttons.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import FormSaveBar from './FormSaveBar.vue';

describe('FormSaveBar', () => {
    it('shows only Save when the page offers no Discard', () => {
        const wrapper = mount(FormSaveBar, { props: { saveLabel: 'Save' } });

        expect(wrapper.findAll('button').map((b) => b.text())).toEqual(['Save']);
        expect(wrapper.find('button').attributes('type')).toBe('submit');
    });

    it('offers Discard and calls the handler', async () => {
        const discard = vi.fn();
        const wrapper = mount(FormSaveBar, { props: { saveLabel: 'Save changes', discardLabel: 'Discard', onDiscard: discard } });

        const buttons = wrapper.findAll('button');
        expect(buttons.map((b) => b.text())).toEqual(['Discard', 'Save changes']);
        await buttons[0].trigger('click');

        expect(discard).toHaveBeenCalledOnce();
    });

    it('disables both buttons while saving', () => {
        const wrapper = mount(FormSaveBar, { props: { saveLabel: 'Save', discardLabel: 'Discard', onDiscard: () => {}, processing: true } });

        expect(wrapper.findAll('button').every((b) => b.attributes('disabled') !== undefined)).toBe(true);
    });

    it('shows a read-only viewer the last-changed line and no buttons', () => {
        const wrapper = mount(FormSaveBar, { props: { saveLabel: 'Save', readOnly: true, lastChanged: 'Last changed by Ann' } });

        expect(wrapper.findAll('button')).toHaveLength(0);
        expect(wrapper.text()).toContain('Last changed by Ann');
    });
});
