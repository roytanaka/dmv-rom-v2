// The one password field (#1243): hidden at first, with its own Show password button.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import PasswordInput from './PasswordInput.vue';

vi.mock('laravel-vue-i18n', () => ({ trans: (key: string) => key }));

describe('PasswordInput', () => {
    it('starts hidden, and the button shows and hides what was typed', async () => {
        const wrapper = mount(PasswordInput, { props: { modelValue: 'secret' } });
        const button = wrapper.get('button');

        expect(wrapper.get('input').attributes('type')).toBe('password');
        expect(button.attributes()).toMatchObject({ type: 'button', 'aria-pressed': 'false', 'aria-label': 'auth.login.show_password' });

        await button.trigger('click');
        expect(wrapper.get('input').attributes('type')).toBe('text');
        expect(wrapper.get('input').element.value).toBe('secret');
        expect(button.attributes()).toMatchObject({ 'aria-pressed': 'true', 'aria-label': 'auth.login.hide_password' });

        await button.trigger('click');
        expect(wrapper.get('input').attributes('type')).toBe('password');
    });

    it('passes its attributes to the field and reports what is typed', async () => {
        const attrs = {
            id: 'password',
            name: 'password',
            autocomplete: 'new-password',
            required: true,
            'aria-describedby': 'hint',
            placeholder: 'New',
        };
        const wrapper = mount(PasswordInput, { props: { modelValue: '' }, attrs });

        expect(wrapper.get('input').attributes()).toMatchObject({ ...attrs, required: '' });
        expect(wrapper.element.hasAttribute('id')).toBe(false);

        await wrapper.get('input').setValue('typed');
        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['typed']);
    });

    it('keeps the button next to its field in a numbered tab order', () => {
        const wrapper = mount(PasswordInput, { attrs: { tabindex: '2' } });

        expect(wrapper.get('input').attributes('tabindex')).toBe('2');
        expect(wrapper.get('button').attributes('tabindex')).toBe('2');
    });

    it('moves focus to the field', () => {
        const wrapper = mount(PasswordInput, { attachTo: document.body });

        (wrapper.vm as unknown as { focus: () => void }).focus();

        expect(document.activeElement).toBe(wrapper.get('input').element);
        wrapper.unmount();
    });
});
