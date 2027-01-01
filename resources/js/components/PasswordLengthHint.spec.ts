// Password length hint (#1277): the live line under a new password field.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import PasswordLengthHint from './PasswordLengthHint.vue';

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string, replace: Record<string, string> = {}) =>
        [key, ...Object.entries(replace).map(([name, value]) => `${name}=${value}`)].join(' '),
}));

const hint = (password: string, min = 8) => mount(PasswordLengthHint, { props: { id: 'password-hint', password, min } });

describe('PasswordLengthHint', () => {
    it('gives the minimum while the field is empty', () => {
        const wrapper = hint('');

        expect(wrapper.get('#password-hint').text()).toBe('auth.password_length.empty min=8');
        expect(wrapper.find('svg').exists()).toBe(false);
    });

    it('reads the minimum from its prop', () => {
        expect(hint('', 12).get('#password-hint').text()).toBe('auth.password_length.empty min=12');
        expect(hint('abc', 12).get('#password-hint').text()).toBe('auth.password_length.count count=3 min=12');
    });

    it('counts the characters typed below the minimum', () => {
        expect(hint('kestrel').get('#password-hint').text()).toBe('auth.password_length.count count=7 min=8');
    });

    it('says long enough, with a check icon, at the minimum and above', () => {
        for (const password of ['kestrels', 'kestrels and more']) {
            const wrapper = hint(password);

            expect(wrapper.get('#password-hint').text()).toBe('auth.password_length.enough');
            expect(wrapper.get('#password-hint svg').attributes('aria-hidden')).toBe('true');
        }
    });

    it('counts an accented letter or an emoji once, as the server does', () => {
        expect(hint('éléphan').get('#password-hint').text()).toBe('auth.password_length.count count=7 min=8');
        expect(hint('éléphant').get('#password-hint').text()).toBe('auth.password_length.enough');
        expect(hint('🦅🦅🦅🦅🦅🦅🦅').get('#password-hint').text()).toBe('auth.password_length.count count=7 min=8');
    });

    it('announces only the change to long enough, not each keystroke', async () => {
        const wrapper = hint('kestre');
        const live = wrapper.get('[aria-live="polite"]');

        expect(live.text()).toBe('');
        expect(wrapper.get('#password-hint').attributes('aria-live')).toBeUndefined();

        await wrapper.setProps({ password: 'kestrel' });
        expect(live.text()).toBe('');

        await wrapper.setProps({ password: 'kestrels' });
        expect(live.text()).toBe('auth.password_length.enough');

        await wrapper.setProps({ password: 'kestrelss' });
        expect(live.text()).toBe('auth.password_length.enough');
    });
});
