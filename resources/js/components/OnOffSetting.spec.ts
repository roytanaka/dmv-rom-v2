// One on/off setting (#1074): the Switch announces its state, and the details show only
// while the setting is on, or while they hold an error.
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import OnOffSetting from './OnOffSetting.vue';

const mountSetting = (props: { modelValue: boolean; detailsHaveError?: boolean }) =>
    mount(OnOffSetting, {
        props: { id: 'reminders', title: 'Shift reminders', ...props },
        slots: { default: '<p class="details">Days before the shift</p>' },
    });

describe('OnOffSetting', () => {
    it('shows the switch on and its details while on', () => {
        const wrapper = mountSetting({ modelValue: true });
        const toggle = wrapper.get('[role="switch"]');

        expect(toggle.attributes('aria-checked')).toBe('true');
        expect(toggle.attributes('aria-labelledby')).toBe('reminders-title');
        expect(wrapper.find('.details').exists()).toBe(true);
    });

    it('shows the switch off and hides its details while off', () => {
        const wrapper = mountSetting({ modelValue: false });

        expect(wrapper.get('[role="switch"]').attributes('aria-checked')).toBe('false');
        expect(wrapper.find('.details').exists()).toBe(false);
    });

    it('keeps the details in view while off if they hold an error', () => {
        const wrapper = mountSetting({ modelValue: false, detailsHaveError: true });

        expect(wrapper.find('.details').exists()).toBe(true);
    });

    it('turns the setting on with a click', async () => {
        const wrapper = mountSetting({ modelValue: false });
        await wrapper.get('[role="switch"]').trigger('click');

        expect(wrapper.emitted('update:modelValue')).toEqual([[true]]);
    });
});
