import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import WorkPackageComments from '../WorkPackageComments.vue';
import { useWorkPackagesStore } from '../../stores/workPackages.js';

const URL = '/api/projects/kw/sprints/w40/work-packages/3/comments';
const comment = (id, body, can = { delete: true }) => ({ id, body, author: { id: 7, name: 'Ada' }, created_at: '2026-10-25T10:00:00Z', can });
const row = (overrides = {}) => ({ id: 3, sprint_id: 40, title: 'X', comment_count: 1, updated_at: '2026-10-25T11:00:00Z', can: { comment: true }, ...overrides });

function mockApi(list, respond) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if (!opts.method || opts.method === 'GET') return { ok: true, status: 200, json: async () => ({ data: list }) };
        const body = opts.body ? JSON.parse(opts.body) : null;
        writes.push({ method: opts.method, url, body });
        return respond(opts.method, url, body);
    });
    return writes;
}

function mountComments(wp = row()) {
    useWorkPackagesStore().project = 'kw';
    return mount(WorkPackageComments, { props: { slug: 'kw', sprintSlug: 'w40', workPackage: wp }, attachTo: document.body });
}

const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label || b.attributes('aria-label') === label);

describe('WorkPackageComments.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('lists the comments oldest first', async () => {
        mockApi([comment(2, 'Second'), comment(1, 'First')]);
        const wrapper = mountComments();
        await flushPromises();

        expect(wrapper.findAll('.row__body').map((p) => p.text())).toEqual(['First', 'Second']);
    });

    it('names an agent with its person, as chat does', async () => {
        mockApi([{ ...comment(1, 'Takes a slug.'), agent: 'Builder' }]);
        const wrapper = mountComments();
        await flushPromises();

        expect(wrapper.find('li').text()).toContain('Builder for Ada');
    });

    it('adds a comment, and the work package takes its new count', async () => {
        const writes = mockApi([], () => ({ ok: true, status: 201, json: async () => ({ data: comment(5, 'Hi'), work_package: row({ comment_count: 1 }) }) }));
        const wrapper = mountComments(row({ comment_count: 0 }));
        await flushPromises();

        await wrapper.get('textarea').setValue('Hi');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{ method: 'POST', url: URL, body: { body: 'Hi' } }]);
        expect(wrapper.text()).toContain('Hi');
        expect(useWorkPackagesStore().find(3).comment_count).toBe(1);
        expect(wrapper.get('textarea').element.value).toBe('');
    });

    it('deletes a comment only after confirmation', async () => {
        const writes = mockApi([comment(1, 'Oops')], () => ({ ok: true, status: 200, json: async () => ({ work_package: row({ comment_count: 0 }) }) }));
        const wrapper = mountComments();
        await flushPromises();

        await button(wrapper, 'Delete comment').trigger('click');
        expect(writes).toEqual([]);
        await button(wrapper.get('[role="alertdialog"]'), 'Delete').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'DELETE', url: `${URL}/1`, body: null }]);
        expect(wrapper.text()).toContain('No comments yet.');
    });

    it('offers no add box to a viewer who may not comment', async () => {
        mockApi([comment(1, 'Note', {})]);
        const wrapper = mountComments(row({ can: {} }));
        await flushPromises();

        expect(wrapper.find('textarea').exists()).toBe(false);
        expect(button(wrapper, 'Delete comment')).toBeUndefined();
    });
});
