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
const answers = (license, status = 200) => () => ({ status, body: { data: { palette: {}, logo: null, license, can: {} } } });

function mountBar(license, user = { id: 1, name: 'Erik', is_admin: false }) {
    useAuthStore().user = user;
    useInstallationStore().license = license;
    return mount(LicenseBar, { attachTo: document.body });
}

const button = (wrapper, label) => wrapper.findAll('button').find((b) => b.text() === label);

describe('LicenseBar.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('reminds a signed-in user when the installation has no license', () => {
        const wrapper = mountBar(UNLICENSED);

        expect(wrapper.get('.notice-bar').text()).toContain('has no Memrego license');
        expect(wrapper.get('.notice-bar').text()).toContain('10 euro a year');
        expect(button(wrapper, 'Get a license')).toBeDefined();
    });

    it('says when an expired license ran out', () => {
        const wrapper = mountBar({ active: false, expires_on: '2026-11-01' });

        expect(wrapper.get('.notice-bar').text()).toContain('expired on 2026-11-01');
    });

    it('stays away with an active license, or when no one is signed in', () => {
        expect(mountBar(LICENSED).find('.notice-bar').exists()).toBe(false);
        expect(mountBar(UNLICENSED, null).find('.notice-bar').exists()).toBe(false);
    });

    it('comes back when the license runs out', async () => {
        const wrapper = mountBar(LICENSED);

        useInstallationStore().license = { active: false, expires_on: '2027-11-07' };
        await flushPromises();

        expect(wrapper.find('.notice-bar').exists()).toBe(true);
    });

    it('pays (a test payment) and goes away', async () => {
        const writes = mockApi(answers(LICENSED, 201));
        const wrapper = mountBar(UNLICENSED);

        await button(wrapper, 'Get a license').trigger('click');
        expect(wrapper.get('[role="dialog"]').text()).toContain('nothing is charged');
        await button(wrapper, 'Pay 10 euro').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'POST', url: '/api/installation/license/payment', body: null }]);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.find('.notice-bar').exists()).toBe(false);
    });

    it('takes a code, for those who paid another way or got a waiver', async () => {
        const writes = mockApi(answers(LICENSED));
        const wrapper = mountBar(UNLICENSED);

        await button(wrapper, 'Get a license').trigger('click');
        expect(wrapper.get('[role="dialog"]').text()).toContain('waiver');
        await wrapper.get('input[name="code"]').setValue('DBADB-20271107-0123456789ABCDEF');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{ method: 'PUT', url: '/api/installation/license', body: { code: 'DBADB-20271107-0123456789ABCDEF' } }]);
        expect(wrapper.find('.notice-bar').exists()).toBe(false);
    });

    it('keeps the dialog open and says why a code was refused', async () => {
        mockApi(() => ({ status: 422, body: { message: 'Invalid.', errors: { code: ['This is not a license code.'] } } }));
        const wrapper = mountBar(UNLICENSED);

        await button(wrapper, 'Get a license').trigger('click');
        await wrapper.get('input[name="code"]').setValue('nonsense');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toBe('This is not a license code.');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(true);
    });
});
