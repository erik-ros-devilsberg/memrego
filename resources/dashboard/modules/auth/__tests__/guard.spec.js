import { describe, it, expect, beforeEach } from 'vitest';
import { createRouter, createMemoryHistory } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { installAuthGuard } from '../guard.js';
import { authRoutes } from '../routes.js';

const Page = { template: '<div />' };

function setup(user) {
    const auth = useAuthStore();
    auth.boot = async () => { auth.checked = true; };
    auth.user = user;
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [...authRoutes, { path: '/', name: 'overview', component: Page }, { path: '/projects/:slug', component: Page }],
    });
    installAuthGuard(router, auth);
    return router;
}

describe('auth guard', () => {
    beforeEach(() => {});

    it('sends a signed-out visitor to sign in, remembering where they were going', async () => {
        const router = setup(null);

        await router.push('/projects/kw?tab=1');

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe('/projects/kw?tab=1');
    });

    it('lets a signed-out visitor reach the sign-in screens', async () => {
        const router = setup(null);

        await router.push('/two-factor-challenge');

        expect(router.currentRoute.value.name).toBe('two-factor-challenge');
    });

    it('lets a signed-in user through and keeps them off the sign-in screen', async () => {
        const router = setup({ id: 1 });

        await router.push('/projects/kw');
        expect(router.currentRoute.value.path).toBe('/projects/kw');

        await router.push('/login');
        expect(router.currentRoute.value.path).toBe('/');
    });
});
