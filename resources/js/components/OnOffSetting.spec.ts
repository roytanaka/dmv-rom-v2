// One on/off setting (#1074): the On/Off button announces its state, and the details show only
// while the setting is on, or while they hold an error.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import OnOffSetting from './OnOffSetting.vue';

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => (key.endsWith('.on') ? 'On' : 'Off') }));

const mountSetting = (props: { modelValue: boolean; detailsHaveError?: boolean }) =>
    mount(OnOffSetting, {
        props: { id: 'reminders', title: 'Shift reminders', ...props },
        slots: { default: '<p class="details">Days before the shift</p>' },
    });

describe('OnOffSetting', () => {
    it('shows On and its details while on', () => {
        const wrapper = mountSetting({ modelValue: true });
        const button = wrapper.get('button');

        expect(button.text()).toBe('On');
        expect(button.attributes('aria-pressed')).toBe('true');
        expect(wrapper.find('.details').exists()).toBe(true);
    });

    it('shows Off and hides its details while off', () => {
        const wrapper = mountSetting({ modelValue: false });

        expect(wrapper.get('button').text()).toBe('Off');
        expect(wrapper.get('button').attributes('aria-pressed')).toBe('false');
        expect(wrapper.find('.details').exists()).toBe(false);
    });

    it('keeps the details in view while off if they hold an error', () => {
        const wrapper = mountSetting({ modelValue: false, detailsHaveError: true });

        expect(wrapper.find('.details').exists()).toBe(true);
    });

    it('turns the setting on with a click', async () => {
        const wrapper = mountSetting({ modelValue: false });
        await wrapper.get('button').trigger('click');

        expect(wrapper.emitted('update:modelValue')).toEqual([[true]]);
    });
});
