import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import MoveDialog from '../MoveDialog.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import { useProjectsStore } from '../../../projects/stores/projects.js';

const submission = { id: 24, title: 'Render markdown', status: 'new', type: 'feature' };

function project(id, slug, name, status = 'active') {
    return { id, slug, name, status, updated_at: '2026-10-01T10:00:00.000000Z' };
}

function mockApi({ fail = false } = {}) {
    return vi.fn(async (url) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if (fail) return { ok: false, status: 500, json: async () => ({ message: 'nope' }) };
        return { ok: true, status: 200, json: async () => ({ data: { ...submission, project_id: 2 } }) };
    });
}

const mountDialog = () => mount(MoveDialog, { props: { slug: 'kopplr-werkt', submission } });
const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
const sent = () => global.fetch.mock.calls
    .filter(([url, opts]) => opts?.method === 'PUT' && !url.includes('csrf'))
    .map(([url, opts]) => ({ url, body: opts.body ? JSON.parse(opts.body) : null }));

describe('MoveDialog.vue', () => {
    beforeEach(() => {
        useSubmissionsStore().$patch({ project: 'kopplr-werkt' });
        const projects = useProjectsStore();
        projects.apply(project(1, 'kopplr-werkt', 'Kopplr werkt'));
        projects.apply(project(2, 'one-m-news', '1m.news'));
        projects.apply(project(3, 'crew-craft', 'CREW-CRAFT'));
        projects.apply(project(4, 'old', 'Old', 'archived'));
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = mockApi();
    });
    afterEach(() => vi.restoreAllMocks());

    it('offers the viewer\'s other active projects as the target', () => {
        const wrapper = mountDialog();

        expect(wrapper.find('[role="dialog"]').attributes('aria-label')).toBe('Move request');
        expect(wrapper.findAll('option').map((o) => o.text())).toEqual(['1m.news', 'CREW-CRAFT']);
        expect(wrapper.text()).toContain('leaves this project');
    });

    it('moves to the picked project, then closes', async () => {
        const wrapper = mountDialog();

        await wrapper.find('select').setValue('crew-craft');
        await button(wrapper, 'Move').trigger('click');
        await flushPromises();

        expect(sent()).toEqual([{ url: '/api/projects/kopplr-werkt/submissions/24/project', body: { project: 'crew-craft' } }]);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('stays open and says so when the move fails', async () => {
        global.fetch = mockApi({ fail: true });
        const wrapper = mountDialog();

        await button(wrapper, 'Move').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(wrapper.emitted('close')).toBeUndefined();
    });

    it('says so and offers no Move when the viewer has no other project', () => {
        const projects = useProjectsStore();
        projects.remove(2);
        projects.remove(3);
        const wrapper = mountDialog();

        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.text()).toContain('no other project');
        expect(button(wrapper, 'Move')).toBeUndefined();
    });

    it('closes on Cancel without moving', async () => {
        const wrapper = mountDialog();

        await button(wrapper, 'Cancel').trigger('click');

        expect(sent()).toEqual([]);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });
});
