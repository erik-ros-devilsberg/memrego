import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import LicenseBar from '../LicenseBar.vue';
import { useAuthStore } from '../../../auth/stores/auth.js';
import { useInstallationStore } from '../../stores/installation.js';

const UNLICENSED = { active: false, expires_on: null };
const LICENSED = { active: true, expires_on: '2027-11-07' };

function mockApi(respond) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        writes.push({ method: opts.method, url, body: opts.body ? JSON.parse(opts.body) : null });
        const { status, body } = respond();
        return { ok: status < 400, status, json: async () => body };
    });
    return writes;
}
const answers = (license, status = 200) => () => ({ status, body: { data: { palette: {}, logo: null, license, code: 'KRTBNW', can: {} } } });

function mountBar(license, user = { id: 1, name: 'Erik', is_admin: false }) {
    useAuthStore().user = user;
    useInstallationStore().license = license;
    return mount(LicenseBar, { attachTo: document.body });
}

const button = (wrapper, label) => wrapper.findAll('button').find((b) => b.text() === label);

describe('LicenseBar.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('reminds a signed-in user when the installation has no licence', () => {
        const wrapper = mountBar(UNLICENSED);

        expect(wrapper.get('.notice-bar').text()).toContain('has no Memrego licence');
        expect(wrapper.get('.notice-bar').text()).toContain('10 euro a year');
        expect(button(wrapper, 'Get a licence')).toBeDefined();
    });

    it('says when an expired licence ran out', () => {
        const wrapper = mountBar({ active: false, expires_on: '2026-11-01' });

        expect(wrapper.get('.notice-bar').text()).toContain('expired on 2026-11-01');
    });

    it('stays away with an active licence, or when no one is signed in', () => {
        expect(mountBar(LICENSED).find('.notice-bar').exists()).toBe(false);
        expect(mountBar(UNLICENSED, null).find('.notice-bar').exists()).toBe(false);
    });

    it('comes back when the licence runs out', async () => {
        const wrapper = mountBar(LICENSED);

        useInstallationStore().license = { active: false, expires_on: '2027-11-07' };
        await flushPromises();

        expect(wrapper.find('.notice-bar').exists()).toBe(true);
    });

    it('shows the installation code and links to the purchase page with it and the way back', async () => {
        const writes = mockApi(answers(UNLICENSED));
        const wrapper = mountBar(UNLICENSED);

        await button(wrapper, 'Get a licence').trigger('click');
        expect(wrapper.find('a.btn--primary').exists()).toBe(false);
        await flushPromises();

        expect(writes).toEqual([{ method: 'POST', url: '/api/installation/code', body: null }]);
        expect(wrapper.get('[role="dialog"]').text()).toContain('KRTBNW');
        const link = wrapper.get('a.btn--primary');
        const url = new URL(link.attributes('href'));
        expect(url.origin + url.pathname).toBe('https://memrego.eu/buy-licence');
        expect(url.searchParams.get('code')).toBe('KRTBNW');
        expect(url.searchParams.get('callback')).toBe(`${window.location.origin}/licence`);
        expect(link.attributes('target')).toBe('_blank');
        expect(wrapper.find('form').exists()).toBe(false);
    });

    it('says so when the installation code could not be loaded', async () => {
        mockApi(() => ({ status: 500, body: {} }));
        const wrapper = mountBar(UNLICENSED);

        await button(wrapper, 'Get a licence').trigger('click');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('Could not load the installation code');
        expect(wrapper.find('a.btn--primary').exists()).toBe(false);
    });

    it('takes a licence code and date under "I have a code", and goes away', async () => {
        mockApi(answers(UNLICENSED));
        const wrapper = mountBar(UNLICENSED);
        await button(wrapper, 'Get a licence').trigger('click');
        await flushPromises();

        await button(wrapper, 'I have a code').trigger('click');
        const writes = mockApi(answers(LICENSED));
        await wrapper.get('input[name="code"]').setValue('BCCQU');
        await wrapper.get('input[name="date"]').setValue('2026-12-10');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{ method: 'PUT', url: '/api/installation/license', body: { code: 'BCCQU', date: '2026-12-10' } }]);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.find('.notice-bar').exists()).toBe(false);
    });
});
