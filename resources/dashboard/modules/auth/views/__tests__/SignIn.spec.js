import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import { ApiError } from '../../../../shared/api.js';
import { useAuthStore } from '../../stores/auth.js';
import SignIn from '../SignIn.vue';

const { push, route } = vi.hoisted(() => ({ push: vi.fn(), route: { query: {} } }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push }), useRoute: () => route }));

function mountSignIn() {
    return mount(SignIn, { global: { stubs: { RouterLink: RouterLinkStub } } });
}

async function submit(wrapper, email = 'erik@devilsberg.com', password = 'secret') {
    await wrapper.find('input[name="email"]').setValue(email);
    await wrapper.find('input[name="password"]').setValue(password);
    await wrapper.find('form').trigger('submit');
    await flushPromises();
}

describe('SignIn.vue', () => {
    beforeEach(() => {
        push.mockReset();
        route.query = {};
    });

    it('signs in and goes where the visitor was heading', async () => {
        route.query = { redirect: '/projects/kw' };
        const auth = useAuthStore();
        auth.signIn = vi.fn(async () => ({ twoFactor: false }));

        await submit(mountSignIn());

        expect(auth.signIn).toHaveBeenCalledWith('erik@devilsberg.com', 'secret', false);
        expect(push).toHaveBeenCalledWith('/projects/kw');
    });

    it('remembers the sign-in only when asked to', async () => {
        const auth = useAuthStore();
        auth.signIn = vi.fn(async () => ({ twoFactor: false }));
        const wrapper = mountSignIn();

        expect(wrapper.find('input[name="remember"]').element.checked).toBe(false);
        await wrapper.find('input[name="remember"]').setValue(true);
        await submit(wrapper);

        expect(auth.signIn).toHaveBeenCalledWith('erik@devilsberg.com', 'secret', true);
    });

    it('goes to the overview when there is nowhere to return to', async () => {
        useAuthStore().signIn = vi.fn(async () => ({ twoFactor: false }));

        await submit(mountSignIn());

        expect(push).toHaveBeenCalledWith('/');
    });

    it('moves on to the challenge, keeping the return path', async () => {
        route.query = { redirect: '/projects/kw' };
        useAuthStore().signIn = vi.fn(async () => ({ twoFactor: true }));

        await submit(mountSignIn());

        expect(push).toHaveBeenCalledWith({ name: 'two-factor-challenge', query: { redirect: '/projects/kw' } });
    });

    it('shows the server message for wrong credentials', async () => {
        useAuthStore().signIn = vi.fn(async () => {
            throw new ApiError('x', 422, { errors: { email: ['These credentials do not match our records.'] } });
        });
        const wrapper = mountSignIn();

        await submit(wrapper);

        expect(wrapper.find('.field__error').text()).toBe('These credentials do not match our records.');
        expect(push).not.toHaveBeenCalled();
    });

    it('says to wait when sign-in is throttled', async () => {
        useAuthStore().signIn = vi.fn(async () => { throw new ApiError('x', 429, {}); });
        const wrapper = mountSignIn();

        await submit(wrapper);

        expect(wrapper.find('.field__error').text()).toContain('Too many attempts');
    });

    it('links to the forgotten-password screen', () => {
        const link = mountSignIn().findAllComponents(RouterLinkStub).find((l) => l.text() === 'Forgot password?');
        expect(link.props('to')).toEqual({ name: 'forgot-password' });
    });
});

describe('SignIn.vue after a reset', () => {
    it('confirms the new password is set', () => {
        route.query = { reset: '1' };
        expect(mountSignIn().find('[role="status"]').text()).toBe('Your password is changed. Sign in with the new one.');
    });
});

describe('SignIn.vue card', () => {
    it('sits in the shared auth card', () => {
        expect(mount(SignIn, { global: { stubs: { RouterLink: true } } }).findComponent({ name: 'AuthCard' }).exists()).toBe(true);
    });
});
