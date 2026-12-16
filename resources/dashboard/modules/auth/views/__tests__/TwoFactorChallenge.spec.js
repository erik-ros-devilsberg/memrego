import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { ApiError } from '../../../../shared/api.js';
import { useAuthStore } from '../../stores/auth.js';
import TwoFactorChallenge from '../TwoFactorChallenge.vue';
import { action } from '../../../../test-find.js';

const { push, route } = vi.hoisted(() => ({ push: vi.fn(), route: { query: {} } }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push }), useRoute: () => route }));

describe('TwoFactorChallenge.vue', () => {
    beforeEach(() => {
        push.mockReset();
        route.query = {};
    });

    it('verifies the authenticator code and goes on', async () => {
        route.query = { redirect: '/projects/kw' };
        const auth = useAuthStore();
        auth.challenge = vi.fn(async () => {});
        const wrapper = mount(TwoFactorChallenge);

        await wrapper.find('input[name="code"]').setValue('123456');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(auth.challenge).toHaveBeenCalledWith({ code: '123456' });
        expect(push).toHaveBeenCalledWith('/projects/kw');
    });

    it('switches to a recovery code', async () => {
        const auth = useAuthStore();
        auth.challenge = vi.fn(async () => {});
        const wrapper = mount(TwoFactorChallenge);

        await action(wrapper, 'switch-code').trigger('click');
        await wrapper.find('input[name="recovery_code"]').setValue('abcd-efgh');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('input[name="code"]').exists()).toBe(false);
        expect(auth.challenge).toHaveBeenCalledWith({ recovery_code: 'abcd-efgh' });
        expect(push).toHaveBeenCalledWith('/');
    });

    it('shows the server message for a wrong code', async () => {
        useAuthStore().challenge = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { code: ['The provided two factor authentication code was invalid.'] } });
        });
        const wrapper = mount(TwoFactorChallenge);

        await wrapper.find('input[name="code"]').setValue('000000');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toBe('The provided two factor authentication code was invalid.');
        expect(push).not.toHaveBeenCalled();
    });
});

describe('TwoFactorChallenge.vue card', () => {
    it('sits in the shared auth card', () => {
        expect(mount(TwoFactorChallenge, { global: { stubs: { RouterLink: true } } }).findComponent({ name: 'AuthCard' }).exists()).toBe(true);
    });
});
