import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import DeclineDialog from '../DeclineDialog.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';

const submission = { id: 24, title: 'Render markdown', status: 'new', type: 'feature' };

function mockApi({ fail = false } = {}) {
    return vi.fn(async (url) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if (fail) return { ok: false, status: 500, json: async () => ({ message: 'nope' }) };
        return { ok: true, status: 200, json: async () => ({ data: { ...submission, status: 'declined' } }) };
    });
}

const mountDialog = () => mount(DeclineDialog, { props: { submission } });
const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
const sent = () => global.fetch.mock.calls
    .filter(([url, opts]) => opts?.method === 'POST' && !url.includes('csrf'))
    .map(([url, opts]) => ({ url, body: opts.body ? JSON.parse(opts.body) : null }));

describe('DeclineDialog.vue', () => {
    beforeEach(() => {
        useSubmissionsStore().$patch({ project: 'kopplr-werkt' });
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = mockApi();
    });
    afterEach(() => vi.restoreAllMocks());

    it('says what declining does and that the requester sees the reason', () => {
        const wrapper = mountDialog();

        expect(wrapper.find('[role="dialog"]').attributes('aria-label')).toBe('Decline request');
        expect(wrapper.text()).toContain('reopen it later');
        expect(wrapper.text()).toContain('the requester sees it');
    });

    it('declines with the reason given, then closes', async () => {
        const wrapper = mountDialog();

        await wrapper.find('textarea').setValue('Covered by the sprint page');
        await button(wrapper, 'Decline').trigger('click');
        await flushPromises();

        expect(sent()).toEqual([{ url: '/api/projects/kopplr-werkt/submissions/24/decline', body: { reason: 'Covered by the sprint page' } }]);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('declines without a reason when none is given', async () => {
        const wrapper = mountDialog();

        await button(wrapper, 'Decline').trigger('click');
        await flushPromises();

        expect(sent()).toEqual([{ url: '/api/projects/kopplr-werkt/submissions/24/decline', body: null }]);
    });

    it('stays open and says so when the decline fails', async () => {
        global.fetch = mockApi({ fail: true });
        const wrapper = mountDialog();

        await button(wrapper, 'Decline').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(wrapper.emitted('close')).toBeUndefined();
    });

    it('closes on Cancel without declining', async () => {
        const wrapper = mountDialog();

        await button(wrapper, 'Cancel').trigger('click');

        expect(sent()).toEqual([]);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });
});
