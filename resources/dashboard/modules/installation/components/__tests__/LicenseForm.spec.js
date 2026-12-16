import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import LicenseForm from '../LicenseForm.vue';
import { today } from '../../../../shared/dates.js';

function mockApi(status, body) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        writes.push(JSON.parse(opts.body));
        return { ok: status < 400, status, json: async () => body };
    });
    return writes;
}
const LICENSED = { data: { palette: {}, logo: null, license: { active: true, expires_on: '2027-12-16' }, can: {} } };

describe('LicenseForm.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); });

    it('starts empty, with today as the date', () => {
        const wrapper = mount(LicenseForm);

        expect(wrapper.get('input[name="code"]').element.value).toBe('');
        expect(wrapper.get('input[name="date"]').element.value).toBe(today());
    });

    it('stores the licence and says it is done', async () => {
        const writes = mockApi(200, LICENSED);
        const wrapper = mount(LicenseForm, { props: { code: 'BCCQU', date: '2026-12-16' } });

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{ code: 'BCCQU', date: '2026-12-16' }]);
        expect(wrapper.emitted('licensed')).toHaveLength(1);
    });

    it('keeps what was typed and says why it was refused', async () => {
        mockApi(422, { message: 'Invalid.', errors: { code: ['This licence expired on 2026-12-15.'] } });
        const wrapper = mount(LicenseForm, { props: { code: 'BCCQU', date: '2025-12-15' } });

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toBe('This licence expired on 2026-12-15.');
        expect(wrapper.get('input[name="code"]').element.value).toBe('BCCQU');
        expect(wrapper.emitted('licensed')).toBeUndefined();
    });

    it('shows a refused date, and a plain message when the server fails', async () => {
        mockApi(422, { message: 'Invalid.', errors: { date: ['The date field must match the format Y-m-d.'] } });
        const wrapper = mount(LicenseForm, { props: { code: 'X' } });
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('[role="alert"]').text()).toContain('The date field');

        mockApi(500, {});
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('[role="alert"]').text()).toBe('Could not use this code. Please try again.');
    });
});
