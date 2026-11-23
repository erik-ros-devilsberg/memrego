import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { ApiError } from '../../../../shared/api.js';
import { useAuthStore } from '../../stores/auth.js';
import TwoFactorSetup from '../TwoFactorSetup.vue';

function setup(user = { id: 1, two_factor: false }) {
    const auth = useAuthStore();
    auth.user = user;
    auth.startTwoFactor = vi.fn(async () => ({ svg: '<svg class="qr"></svg>', secret: 'SECRETKEY', codes: ['code-one', 'code-two'] }));
    auth.confirmTwoFactor = vi.fn(async () => { auth.user = { ...auth.user, two_factor: true }; });
    return auth;
}

describe('TwoFactorSetup.vue', () => {
    it('shows the QR code, the secret and the recovery codes', async () => {
        const auth = setup();
        const wrapper = mount(TwoFactorSetup);
        await flushPromises();

        expect(auth.startTwoFactor).toHaveBeenCalledOnce();
        expect(wrapper.find('svg.qr').exists()).toBe(true);
        expect(wrapper.text()).toContain('SECRETKEY');
        expect(wrapper.text()).toContain('code-one');
        expect(wrapper.text()).toContain('code-two');
    });

    it('asks for the password when the server wants a recent one, then starts', async () => {
        const auth = setup();
        const answer = auth.startTwoFactor;
        auth.startTwoFactor = vi.fn()
            .mockRejectedValueOnce(new ApiError('x', 423, { message: 'Password confirmation required.' }))
            .mockImplementation(answer);
        auth.confirmPassword = vi.fn(async () => {});
        const wrapper = mount(TwoFactorSetup);
        await flushPromises();

        expect(wrapper.find('svg.qr').exists()).toBe(false);
        await wrapper.find('input[name="password"]').setValue('secret');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(auth.confirmPassword).toHaveBeenCalledWith('secret');
        expect(auth.startTwoFactor).toHaveBeenCalledTimes(2);
        expect(wrapper.find('svg.qr').exists()).toBe(true);
        expect(wrapper.find('input[name="password"]').exists()).toBe(false);
    });

    it('says so when the password is wrong, and stays on the password step', async () => {
        const auth = setup();
        auth.startTwoFactor = vi.fn().mockRejectedValue(new ApiError('x', 423, {}));
        auth.confirmPassword = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { password: ['The provided password was incorrect.'] } });
        });
        const wrapper = mount(TwoFactorSetup);
        await flushPromises();

        await wrapper.find('input[name="password"]').setValue('wrong');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toBe('The provided password was incorrect.');
        expect(wrapper.find('input[name="password"]').exists()).toBe(true);
    });

    it('confirms with the code and says it is on', async () => {
        const auth = setup();
        const wrapper = mount(TwoFactorSetup);
        await flushPromises();

        await wrapper.find('input[name="code"]').setValue('123456');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(auth.confirmTwoFactor).toHaveBeenCalledWith('123456');
        expect(wrapper.find('[role="status"]').text()).toContain('Two-factor is on');
        expect(wrapper.find('form').exists()).toBe(false);
    });

    it('rejects a wrong code inline', async () => {
        const auth = setup();
        auth.confirmTwoFactor = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { code: ['The provided two factor authentication code was invalid.'] } });
        });
        const wrapper = mount(TwoFactorSetup);
        await flushPromises();

        await wrapper.find('input[name="code"]').setValue('000000');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toBe('The provided two factor authentication code was invalid.');
    });

    it('does not start again when two-factor is already on', async () => {
        const auth = setup({ id: 1, two_factor: true });
        const wrapper = mount(TwoFactorSetup);
        await flushPromises();

        expect(auth.startTwoFactor).not.toHaveBeenCalled();
        expect(wrapper.find('[role="status"]').text()).toContain('Two-factor is on');
    });
});

describe('TwoFactorSetup.vue card', () => {
    it('sits in the shared auth card', () => {
        expect(mount(TwoFactorSetup, { global: { stubs: { RouterLink: true } } }).findComponent({ name: 'AuthCard' }).exists()).toBe(true);
    });
});
