import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import { ApiError } from '../../../../shared/api.js';
import { useAuthStore } from '../../stores/auth.js';
import ForgotPassword from '../ForgotPassword.vue';

const mountPage = () => mount(ForgotPassword, { global: { stubs: { RouterLink: RouterLinkStub } } });

describe('ForgotPassword.vue', () => {
    it('sends the link and shows the same answer whatever the address', async () => {
        const auth = useAuthStore();
        auth.requestReset = vi.fn(async () => 'We have emailed your password reset link.');
        const wrapper = mountPage();

        await wrapper.find('input[name="email"]').setValue('erik@devilsberg.com');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(auth.requestReset).toHaveBeenCalledWith('erik@devilsberg.com');
        expect(wrapper.find('[role="status"]').text()).toBe('We have emailed your password reset link.');
    });

    it('shows a validation message', async () => {
        useAuthStore().requestReset = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { email: ['The email field must be a valid email address.'] } });
        });
        const wrapper = mountPage();

        await wrapper.find('input[name="email"]').setValue('nope');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toBe('The email field must be a valid email address.');
    });

    it('leads back to sign in', () => {
        const link = mountPage().findAllComponents(RouterLinkStub).find((l) => l.text() === 'Back to sign in');
        expect(link.props('to')).toEqual({ name: 'login' });
    });
});

describe('ForgotPassword.vue card', () => {
    it('sits in the shared auth card', () => {
        expect(mount(ForgotPassword, { global: { stubs: { RouterLink: true } } }).findComponent({ name: 'AuthCard' }).exists()).toBe(true);
    });
});
