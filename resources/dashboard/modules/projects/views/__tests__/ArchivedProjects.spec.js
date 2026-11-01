import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import ArchivedProjects from '../ArchivedProjects.vue';
import { useProjectsStore } from '../../stores/projects.js';

const OLD = { id: 2, slug: 'old', name: 'Old', status: 'archived', updated_at: '2026-10-01T00:00:00Z', can: { update: false, reactivate: true } };
const KEPT = { id: 3, slug: 'kept', name: 'Kept', status: 'archived', updated_at: '2026-10-01T00:00:00Z', can: { update: false, reactivate: false } };

// The projects are the store's (loaded once); the page reads them and writes
// the reactivation through the store.
function mountPage() {
    const store = useProjectsStore();
    [{ id: 1, slug: 'live', name: 'Live', status: 'active' }, OLD, KEPT].forEach((p) => store.apply(p));
    store.loaded = true;
    return mount(ArchivedProjects, { global: { stubs: { AppHeader: true, RouterLink: RouterLinkStub } } });
}

const rows = (wrapper) => wrapper.findAll('[data-archived-project]');
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);

describe('ArchivedProjects.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('lists only the archived projects, each linking to its project', () => {
        const wrapper = mountPage();

        expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Kept', 'Old']);
        expect(rows(wrapper)[1].findComponent(RouterLinkStub).props('to')).toBe('/projects/old');
    });

    it('offers Reactivate only to who may reactivate the project, and the project leaves the list', async () => {
        const writes = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            writes.push({ method: opts.method, url, body: JSON.parse(opts.body) });
            return { ok: true, status: 200, json: async () => ({ data: { ...OLD, status: 'active', updated_at: '2026-10-02T00:00:00Z' } }) };
        });
        const wrapper = mountPage();

        expect(button(rows(wrapper)[0], 'Reactivate')).toBeUndefined();
        await button(rows(wrapper)[1], 'Reactivate').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'PATCH', url: '/api/projects/old', body: { status: 'active' } }]);
        expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Kept']);
    });

    it('says so when nothing is archived', () => {
        const store = useProjectsStore();
        store.loaded = true;
        const wrapper = mount(ArchivedProjects, { global: { stubs: { AppHeader: true, RouterLink: RouterLinkStub } } });

        expect(wrapper.text()).toContain('No archived projects');
    });
});
