import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { ApiError } from '../../../../shared/api.js';
import { useAuthStore } from '../../stores/auth.js';
import ResetPassword from '../ResetPassword.vue';

const { push, route } = vi.hoisted(() => ({ push: vi.fn(), route: { params: {}, query: {} } }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push }), useRoute: () => route }));

async function fill(wrapper, password = 'new-secure-password', confirm = password) {
    await wrapper.find('input[name="password"]').setValue(password);
    await wrapper.find('input[name="password_confirmation"]').setValue(confirm);
    await wrapper.find('form').trigger('submit');
    await flushPromises();
}

describe('ResetPassword.vue', () => {
    beforeEach(() => {
        push.mockReset();
        route.params = { token: 'tok123' };
        route.query = { email: 'erik@devilsberg.com' };
    });

    it('takes the token from the link and the email from its query, then goes to sign in', async () => {
        const auth = useAuthStore();
        auth.resetPassword = vi.fn(async () => {});
        const wrapper = mount(ResetPassword);

        expect(wrapper.find('input[name="email"]').element.value).toBe('erik@devilsberg.com');
        await fill(wrapper);

        expect(auth.resetPassword).toHaveBeenCalledWith({
            token: 'tok123',
            email: 'erik@devilsberg.com',
            password: 'new-secure-password',
            password_confirmation: 'new-secure-password',
        });
        expect(push).toHaveBeenCalledWith({ name: 'login', query: { reset: '1' } });
    });

    it('shows the first server message, e.g. an expired link', async () => {
        useAuthStore().resetPassword = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { email: ['This password reset token is invalid.'] } });
        });
        const wrapper = mount(ResetPassword);

        await fill(wrapper);

        expect(wrapper.find('.field__error').text()).toBe('This password reset token is invalid.');
        expect(push).not.toHaveBeenCalled();
    });
});

describe('ResetPassword.vue card', () => {
    it('sits in the shared auth card', () => {
        expect(mount(ResetPassword, { global: { stubs: { RouterLink: true } } }).findComponent({ name: 'AuthCard' }).exists()).toBe(true);
    });
});
