import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { flushPromises, mount } from '@vue/test-utils';
import { routes } from '../../../../shared/router.js';
import { installAuthGuard } from '../../../auth/guard.js';
import { useAuthStore } from '../../../auth/stores/auth.js';
import { useInstallationStore } from '../../stores/installation.js';
import LicenseReturn from '../LicenseReturn.vue';

const BACK = '/licence?licence_code=BCCQU&licence_date=2026-12-16';

function mockApi(status, body) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        writes.push({ method: opts.method, url, body: JSON.parse(opts.body) });
        return { ok: status < 400, status, json: async () => body };
    });
    return writes;
}
const licensed = { data: { palette: {}, logo: null, license: { active: true, expires_on: '2027-12-16' }, code: 'KRTBNW', can: {} } };

async function mountAt(path) {
    const router = createRouter({ history: createMemoryHistory(), routes });
    await router.push(path);
    const wrapper = mount(LicenseReturn, { global: { plugins: [router], stubs: { AppHeader: true } } });
    await flushPromises();
    return wrapper;
}

describe('LicenseReturn.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); });

    it('stores the licence the website sent back, without any typing', async () => {
        const writes = mockApi(200, licensed);
        const wrapper = await mountAt(BACK);

        expect(writes).toEqual([{ method: 'PUT', url: '/api/installation/license', body: { code: 'BCCQU', date: '2026-12-16' } }]);
        expect(wrapper.text()).toContain('licensed through 2027-12-16');
        expect(wrapper.find('form').exists()).toBe(false);
        expect(useInstallationStore().unlicensed).toBe(false);
    });

    it('says why a licence was refused, and lets the user correct it', async () => {
        mockApi(422, { errors: { code: ['This licence code is not valid for installation KRTBNW and this licence date.'] } });
        const wrapper = await mountAt(BACK);

        expect(wrapper.get('[role="alert"]').text()).toContain('not valid for installation KRTBNW');
        expect(wrapper.get('input[name="code"]').element.value).toBe('BCCQU');
        expect(wrapper.get('input[name="date"]').element.value).toBe('2026-12-16');
    });

    it('asks for the licence when the address carries none, and sends nothing', async () => {
        const writes = mockApi(200, licensed);
        const wrapper = await mountAt('/licence');

        expect(writes).toEqual([]);
        expect(wrapper.find('form').exists()).toBe(true);
    });

    it('waits for a signed-out buyer to sign in, then continues with the licence', async () => {
        const auth = useAuthStore();
        auth.boot = async () => { auth.checked = true; };
        const router = createRouter({ history: createMemoryHistory(), routes });
        installAuthGuard(router, auth);

        await router.push(BACK);
        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe(BACK);

        auth.user = { id: 1 };
        await router.push(router.currentRoute.value.query.redirect);
        expect(router.currentRoute.value.name).toBe('licence');
        expect(router.currentRoute.value.query).toEqual({ licence_code: 'BCCQU', licence_date: '2026-12-16' });
    });
});
